<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Actions;

use App\Domain\Accounting\DTOs\JournalEntry;
use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Services\DocumentNumberService;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Accounting\Support\JournalLines;
use App\Domain\CashBank\Enums\CashTransactionType;
use App\Domain\CashBank\Exceptions\CashBankException;
use App\Domain\CashBank\Models\CashTransaction;
use App\Domain\CashBank\Models\CashTransactionLine;
use App\Domain\CashBank\Services\CashAccounts;
use App\Domain\CashBank\Services\CashDocumentRules;
use App\Domain\CashBank\Services\CashTransactionCalculator;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Tax\Enums\TaxType;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Posting transaksi kas & bank (PRD 7.4). Setiap baris jurnal membawa cabangnya (D-084).
 *
 * - Kas masuk: (D) Kas/Bank, (K) akun baris.
 * - Kas keluar: (D) akun baris (DPP, + PPN bila dikapitalisasi), (D) PPN Masukan, (K) Utang PPh, (K) Kas/Bank.
 * - Transfer: (D) rekening tujuan [cabang tujuan], (K) rekening asal [cabang asal]; biaya admin (D) Beban Adm. Bank, (K) rekening asal.
 */
final class PostCashTransactionAction
{
    public function __construct(
        private readonly CashDocumentRules $rules,
        private readonly CashAccounts $accounts,
        private readonly CashTransactionCalculator $calculator,
        private readonly DocumentNumberService $numbers,
        private readonly JournalService $journals,
    ) {}

    public function execute(User $actor, CashTransaction $transaction): CashTransaction
    {
        return DB::transaction(function () use ($actor, $transaction): CashTransaction {
            $transaction = $this->rules->lockDraft($transaction);

            foreach ($transaction->branchIds() as $branchId) {
                $this->rules->ensureBranch($actor, $branchId);
            }

            $this->rules->ensureOpenPeriod($transaction->date);
            $branch = $this->rules->branch($actor, $transaction->branch_id);
            $cashAccount = $this->rules->cashAccount($actor, $transaction->cash_bank_account_id, $branch->id);

            $lines = match ($transaction->type) {
                CashTransactionType::Transfer => $this->transferLines($actor, $transaction, $cashAccount->account_id),
                default => $this->recalculate($transaction)->documentLines($transaction, $cashAccount->account_id),
            };

            $transaction->forceFill([
                'number' => $this->numbers->next($transaction->type->documentType(), $branch, $transaction->date),
            ])->save();

            $journal = $this->journals->record(new JournalEntry(
                date: $transaction->date,
                branchId: $transaction->branch_id,
                description: $this->description($transaction),
                origin: JournalOrigin::Document,
                lines: $lines->toArray(),
                reference: $transaction->number,
                source: $transaction,
            ));

            $transaction->forceFill([
                'status' => SalesDocumentStatus::Posted,
                'journal_id' => $journal->id,
                'posted_at' => now(),
                'posted_by' => $actor->id,
            ])->save();

            $this->storeTaxes($transaction);

            return $transaction->refresh();
        });
    }

    /**
     * Hitung ulang pajak dengan tarif yang berlaku pada tanggal transaksi, lalu simpan baris & total.
     */
    private function recalculate(CashTransaction $transaction): self
    {
        $supplier = $transaction->supplier_id === null ? null : Supplier::query()->withTrashed()->find($transaction->supplier_id);
        $calculation = $this->calculator->calculate($transaction->type, [
            'prices_include_vat' => $transaction->prices_include_vat,
            'vat_rate_id' => $transaction->vat_rate_id,
            'withholding_rate_id' => $transaction->withholding_rate_id,
            'lines' => $transaction->lines()->get()->map(fn (CashTransactionLine $line): array => [
                'account_id' => $line->account_id,
                'description' => $line->description,
                'amount' => $line->amount->toDecimalString(),
                'is_vat_applicable' => $line->is_vat_applicable,
                'is_withholding_applicable' => $line->is_withholding_applicable,
            ])->all(),
        ], $supplier, $transaction->date);

        $transaction->forceFill([
            'vat_rate_id' => $calculation->vatRate?->id,
            'vat_capitalized' => $calculation->vatCapitalized,
            ...array_intersect_key($calculation->totals, array_flip(CashTransaction::MONEY)),
        ])->save();

        $transaction->lines()->delete();

        foreach ($calculation->lines as $line) {
            $transaction->lines()->create($line);
        }

        return $this;
    }

    private function documentLines(CashTransaction $transaction, int $cashAccountId): JournalLines
    {
        $journal = new JournalLines;
        $partner = $transaction->partner();
        $transaction->load(['lines', 'vatRate', 'withholdingRate']);

        if ($transaction->type === CashTransactionType::In) {
            $journal->debit($cashAccountId, $transaction->amount);

            foreach ($transaction->lines as $line) {
                $journal->credit($line->account_id, $line->cost_amount, memo: $line->description);
            }

            return $journal;
        }

        foreach ($transaction->lines as $line) {
            $journal->debit($line->account_id, $line->cost_amount, memo: $line->description);
        }

        if (! $transaction->vat_capitalized) {
            $journal->debit($this->accounts->vatIn($transaction->vatRate), $transaction->vat, partner: $partner);
        }

        return $journal
            ->credit($this->accounts->withholdingPayable($transaction->withholdingRate), $transaction->withholding, partner: $partner)
            ->credit($cashAccountId, $transaction->amount);
    }

    private function transferLines(User $actor, CashTransaction $transaction, int $fromAccountId): JournalLines
    {
        $toBranch = $this->rules->branch($actor, $transaction->to_branch_id);
        $toAccount = $this->rules->cashAccount($actor, $transaction->to_cash_bank_account_id, $toBranch->id, 'to_cash_account_invalid');

        if ($toAccount->account_id === $fromAccountId) {
            throw CashBankException::make('transfer_same_account');
        }

        return (new JournalLines)
            ->debit($toAccount->account_id, $transaction->amount, $toBranch->id)
            ->credit($fromAccountId, $transaction->amount, $transaction->branch_id)
            ->debit($this->accounts->bankCharges(), $transaction->fee, $transaction->branch_id)
            ->credit($fromAccountId, $transaction->fee, $transaction->branch_id);
    }

    private function description(CashTransaction $transaction): string
    {
        if ($transaction->type === CashTransactionType::Transfer) {
            $transaction->loadMissing(['cashBankAccount.account', 'toCashBankAccount.account']);

            return __('cash.journal.transfer', [
                'number' => $transaction->number,
                'from' => $transaction->cashBankAccount->account->name,
                'to' => $transaction->toCashBankAccount?->account->name,
            ]);
        }

        $party = $transaction->counterpartyName();

        return __('cash.journal.'.$transaction->type->value, ['number' => $transaction->number])
            .($party !== null ? ' · '.$party : '')
            .(filled($transaction->notes) ? ' · '.str($transaction->notes)->limit(120) : '');
    }

    private function storeTaxes(CashTransaction $transaction): void
    {
        $transaction->taxes()->delete();

        if ($transaction->vat_rate_id !== null && $transaction->vat->isPositive()) {
            $transaction->taxes()->create(['tax_rate_id' => $transaction->vat_rate_id, 'type' => TaxType::Vat, 'base' => $transaction->vat_base, 'amount' => $transaction->vat]);
        }

        if ($transaction->withholding_rate_id !== null && $transaction->withholding->isPositive()) {
            $transaction->taxes()->create(['tax_rate_id' => $transaction->withholding_rate_id, 'type' => $transaction->withholdingRate->type, 'base' => $transaction->withholding_base, 'amount' => $transaction->withholding]);
        }
    }
}

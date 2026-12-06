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
use App\Domain\CashBank\Models\CashIn;
use App\Domain\CashBank\Models\CashOut;
use App\Domain\CashBank\Models\CashTransaction;
use App\Domain\CashBank\Services\CashAccounts;
use App\Domain\CashBank\Services\CashDocumentRules;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Sales\Enums\PaymentType;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\SalesReturn;
use App\Models\User;
use App\Support\Formatting\Rupiah;
use Illuminate\Support\Facades\DB;

/**
 * Pengembalian sisa uang muka secara tunai (D-085), langsung diposting.
 *
 * - Uang muka pelanggan (penerimaan / retur penjualan) → kas keluar: (D) Uang Muka Pelanggan, (K) Kas/Bank.
 * - Uang muka pembelian (pembayaran supplier / retur pembelian) → kas masuk: (D) Kas/Bank, (K) Uang Muka Pembelian.
 */
final class RefundDepositAction
{
    public function __construct(
        private readonly CashDocumentRules $rules,
        private readonly CashAccounts $accounts,
        private readonly DocumentNumberService $numbers,
        private readonly JournalService $journals,
    ) {}

    /**
     * @param  array<string, mixed>  $data  date, cash_bank_account_id, amount, notes
     */
    public function execute(User $actor, Payment|SalesReturn|PurchaseReturn $source, array $data): CashTransaction
    {
        return DB::transaction(function () use ($actor, $source, $data): CashTransaction {
            /** @var Payment|SalesReturn|PurchaseReturn $source */
            $source = $source->newQuery()->lockForUpdate()->findOrFail($source->getKey());
            $this->rules->ensureBranch($actor, $source->branch_id);

            if ($source->status !== SalesDocumentStatus::Posted || ! $source->deposit_remaining->isPositive()) {
                throw CashBankException::make('deposit_unavailable');
            }

            $date = $this->rules->date($data['date'] ?? null);
            $this->rules->ensureOpenPeriod($date);
            $branch = $this->rules->branch($actor, $source->branch_id);
            $cashAccount = $this->rules->cashAccount($actor, $data['cash_bank_account_id'] ?? null, $branch->id);
            $amount = $this->rules->money($data['amount'] ?? null);

            if ($date->lessThan($source->date)) {
                throw CashBankException::make('refund_date_invalid', ['source' => $source->number, 'date' => $source->date->format('d/m/Y')]);
            }

            if (! $amount->isPositive() || $amount->isGreaterThan($source->deposit_remaining)) {
                throw CashBankException::make('refund_exceeds_remaining', ['remaining' => Rupiah::display($source->deposit_remaining)]);
            }

            $fromSupplier = $source instanceof SupplierPayment || $source instanceof PurchaseReturn
                || ($source instanceof Payment && $source->type === PaymentType::Pay);
            $partner = $fromSupplier ? $source->supplier : $source->customer;
            $depositAccount = $fromSupplier ? $this->accounts->supplierDeposit() : $this->accounts->customerDeposit();
            $notes = filled($data['notes'] ?? null) ? mb_substr(trim((string) $data['notes']), 0, 1000) : null;

            $transaction = $fromSupplier ? new CashIn : new CashOut;
            $transaction->fill([
                'date' => $date,
                'branch_id' => $branch->id,
                'cash_bank_account_id' => $cashAccount->id,
                'customer_id' => $fromSupplier ? null : $partner->id,
                'supplier_id' => $fromSupplier ? $partner->id : null,
                'reference' => $source->number,
                'notes' => $notes,
                'subtotal' => $amount,
                'dpp' => $amount,
                'amount' => $amount,
            ]);
            $transaction->source()->associate($source);
            $transaction->save();

            $transaction->lines()->create([
                'line_no' => 1,
                'account_id' => $depositAccount,
                'description' => __('cash.refund.line', ['source' => $source->number]),
                'amount' => $amount,
                'dpp' => $amount,
                'cost_amount' => $amount,
            ]);

            $transaction->forceFill(['number' => $this->numbers->next($transaction->type->documentType(), $branch, $date)])->save();

            $lines = $transaction->type === CashTransactionType::In
                ? (new JournalLines)->debit($cashAccount->account_id, $amount)->credit($depositAccount, $amount, partner: $partner)
                : (new JournalLines)->debit($depositAccount, $amount, partner: $partner)->credit($cashAccount->account_id, $amount);

            $journal = $this->journals->record(new JournalEntry(
                date: $date,
                branchId: $branch->id,
                description: __('cash.journal.refund', ['number' => $transaction->number, 'source' => $source->number, 'partner' => $partner->name]),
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

            $source->forceFill(['deposit_remaining' => $source->deposit_remaining->minus($amount)])->save();

            return $transaction->refresh();
        });
    }
}

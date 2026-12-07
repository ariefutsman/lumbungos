<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Actions;

use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Models\JournalLine;
use App\Domain\CashBank\Enums\BankLineStatus;
use App\Domain\CashBank\Enums\BankTransactionKind;
use App\Domain\CashBank\Enums\CashTransactionType;
use App\Domain\CashBank\Exceptions\BankException;
use App\Domain\CashBank\Models\BankStatementLine;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\CashBank\Services\BankMatcher;
use App\Domain\Purchasing\Actions\PostSupplierPaymentAction;
use App\Domain\Purchasing\Actions\SaveSupplierPaymentAction;
use App\Domain\Sales\Actions\PostReceiptAction;
use App\Domain\Sales\Actions\SaveReceiptAction;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * "Buat transaksi" dari baris mutasi yang belum ada di buku (PRD 10.2): kas masuk/keluar, penerimaan pelanggan,
 * atau pembayaran supplier, bertanggal & bernominal sama dengan mutasi, lewat action resmi lalu langsung diposting
 * dan dicocokkan (status `created`). Alokasi faktur opsional; sisanya menjadi uang muka sesuai aturan dokumennya.
 */
final class CreateTransactionFromBankLineAction
{
    public function __construct(private readonly BankMatcher $matcher) {}

    /**
     * @param  array<string, mixed>  $data  branch_id, account_id (kas masuk/keluar), customer_id/supplier_id, allocations, notes
     */
    public function execute(User $actor, BankStatementLine $line, BankTransactionKind $kind, array $data): BankStatementLine
    {
        $this->authorize($actor, $kind);

        return DB::transaction(function () use ($actor, $line, $kind, $data): BankStatementLine {
            $line = $this->matcher->lockUnmatched($line);

            if ($kind->isIncoming() !== $line->isIncoming()) {
                throw BankException::make('kind_direction');
            }

            $cashBank = CashBankAccount::query()->findOrFail($line->cash_bank_account_id);
            $common = [
                'date' => $line->date->toDateString(),
                'branch_id' => $data['branch_id'] ?? $cashBank->branch_id,
                'cash_bank_account_id' => $cashBank->id,
                'reference' => $data['reference'] ?? null,
                'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : $line->description,
            ];
            $amount = $line->amount()->toDecimalString();

            $document = match ($kind) {
                BankTransactionKind::CashIn, BankTransactionKind::CashOut => $this->cash($actor, $kind, $common, $amount, $data, $line),
                BankTransactionKind::Receipt => app(PostReceiptAction::class)->execute($actor, app(SaveReceiptAction::class)->execute($actor, [
                    ...$common,
                    'customer_id' => $data['customer_id'] ?? null,
                    'amount' => $amount,
                    'allocations' => $data['allocations'] ?? [],
                ])),
                BankTransactionKind::SupplierPayment => app(PostSupplierPaymentAction::class)->execute($actor, app(SaveSupplierPaymentAction::class)->execute($actor, [
                    ...$common,
                    'supplier_id' => $data['supplier_id'] ?? null,
                    'amount' => $amount,
                    'allocations' => $data['allocations'] ?? [],
                ])),
            };

            $this->matcher->attach($line, $this->bankJournalLine($document, $cashBank, $line), BankLineStatus::Created, $actor);
            $line->forceFill(['source_type' => $document->getMorphClass(), 'source_id' => $document->getKey()])->save();

            return $line;
        });
    }

    /**
     * @param  array<string, mixed>  $common
     * @param  array<string, mixed>  $data
     */
    private function cash(User $actor, BankTransactionKind $kind, array $common, string $amount, array $data, BankStatementLine $line): Model
    {
        $transaction = app(SaveCashTransactionAction::class)->execute(
            $actor,
            $kind === BankTransactionKind::CashIn ? CashTransactionType::In : CashTransactionType::Out,
            [
                ...$common,
                'counterparty' => $data['counterparty'] ?? null,
                'lines' => [[
                    'account_id' => $data['account_id'] ?? null,
                    'amount' => $amount,
                    'description' => mb_substr($line->description, 0, 255),
                ]],
            ],
        );

        return app(PostCashTransactionAction::class)->execute($actor, $transaction);
    }

    private function bankJournalLine(Model $document, CashBankAccount $cashBank, BankStatementLine $line): JournalLine
    {
        $journalIds = Journal::query()
            ->where('source_type', $document->getMorphClass())
            ->where('source_id', $document->getKey())
            ->where('status', JournalStatus::Posted->value)
            ->pluck('id');

        return JournalLine::query()
            ->whereIn('journal_id', $journalIds)
            ->where('account_id', $cashBank->account_id)
            ->where($line->isIncoming() ? 'debit' : 'credit', $line->amount()->toDecimalString())
            ->whereDoesntHave('bankStatementLine')
            ->orderBy('id')
            ->first() ?? throw BankException::make('created_not_matched');
    }

    private function authorize(User $actor, BankTransactionKind $kind): void
    {
        $permissions = match ($kind) {
            BankTransactionKind::CashIn, BankTransactionKind::CashOut => [Permission::CashCreate, Permission::CashPost],
            BankTransactionKind::Receipt => [Permission::SalesCreate, Permission::SalesPost],
            BankTransactionKind::SupplierPayment => [Permission::PurchaseCreate, Permission::PurchasePost],
        };

        foreach ([Permission::BankReconcile, ...$permissions] as $permission) {
            if (! $actor->can($permission->value)) {
                throw BankException::make('forbidden');
            }
        }
    }
}

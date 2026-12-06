<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Actions;

use App\Domain\CashBank\Enums\CashTransactionType;
use App\Domain\CashBank\Exceptions\CashBankException;
use App\Domain\CashBank\Models\CashIn;
use App\Domain\CashBank\Models\CashOut;
use App\Domain\CashBank\Models\CashTransaction;
use App\Domain\CashBank\Models\CashTransfer;
use App\Domain\CashBank\Services\CashDocumentRules;
use App\Domain\CashBank\Services\CashTransactionCalculator;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Sales\Models\Customer;
use App\Domain\Tenancy\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Simpan draft kas masuk, kas keluar, atau transfer kas/bank (PRD 7.4). Penomoran & jurnal saat posting.
 */
final class SaveCashTransactionAction
{
    public function __construct(
        private readonly CashDocumentRules $rules,
        private readonly CashTransactionCalculator $calculator,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, CashTransactionType $type, array $data, ?CashTransaction $transaction = null): CashTransaction
    {
        return DB::transaction(function () use ($actor, $type, $data, $transaction): CashTransaction {
            if ($transaction !== null) {
                $transaction = $this->rules->lockDraft($transaction);

                if ($transaction->type !== $type || $transaction->isRefund()) {
                    throw CashBankException::make('not_draft');
                }

                foreach ($transaction->branchIds() as $branchId) {
                    $this->rules->ensureBranch($actor, $branchId);
                }
            }

            $date = $this->rules->date($data['date'] ?? null);
            $branch = $this->rules->branch($actor, $data['branch_id'] ?? null);
            $cashAccount = $this->rules->cashAccount($actor, $data['cash_bank_account_id'] ?? null, $branch->id);

            $transaction ??= match ($type) {
                CashTransactionType::In => new CashIn,
                CashTransactionType::Out => new CashOut,
                CashTransactionType::Transfer => new CashTransfer,
            };

            $common = [
                'date' => $date,
                'branch_id' => $branch->id,
                'cash_bank_account_id' => $cashAccount->id,
                'reference' => $this->text($data['reference'] ?? null, 100),
                'notes' => $this->text($data['notes'] ?? null, 1000),
            ];

            if ($type === CashTransactionType::Transfer) {
                $transaction->forceFill(['type' => $type])->fill([...$common, ...$this->transfer($actor, $data, $branch, $cashAccount->id)])->save();

                return $transaction->refresh();
            }

            [$customer, $supplier] = $this->partner($type, $data);
            $calculation = $this->calculator->calculate($type, $data, $supplier, $date);
            $hasVat = $calculation->vatRate !== null;

            $transaction->forceFill(['type' => $type])->fill([
                ...$common,
                'customer_id' => $customer?->id,
                'supplier_id' => $supplier?->id,
                'counterparty' => $this->text($data['counterparty'] ?? null, 150),
                'prices_include_vat' => $hasVat && (bool) ($data['prices_include_vat'] ?? false),
                'vat_rate_id' => $calculation->vatRate?->id,
                'withholding_rate_id' => $calculation->withholdingRate?->id,
                'tax_invoice_number' => $hasVat ? $this->text($data['tax_invoice_number'] ?? null, 50) : null,
                'tax_invoice_date' => $hasVat && filled($data['tax_invoice_date'] ?? null) ? $this->rules->date($data['tax_invoice_date']) : null,
                'vat_capitalized' => $calculation->vatCapitalized,
                ...array_intersect_key($calculation->totals, array_flip(CashTransaction::MONEY)),
            ])->save();

            $transaction->lines()->delete();

            foreach ($calculation->lines as $line) {
                $transaction->lines()->create($line);
            }

            return $transaction->refresh();
        });
    }

    /**
     * Rekening & cabang tujuan, nominal, dan biaya admin transfer (D-084).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function transfer(User $actor, array $data, Branch $branch, int $fromId): array
    {
        $toBranch = $this->rules->branch($actor, blank($data['to_branch_id'] ?? null) ? $branch->id : $data['to_branch_id']);
        $toAccount = $this->rules->cashAccount($actor, $data['to_cash_bank_account_id'] ?? null, $toBranch->id, 'to_cash_account_invalid');

        if ($toAccount->id === $fromId) {
            throw CashBankException::make('transfer_same_account');
        }

        $amount = $this->rules->money($data['amount'] ?? null);
        $fee = $this->rules->money($data['fee'] ?? null, 'fee_invalid');

        if (! $amount->isPositive()) {
            throw CashBankException::make('amount_invalid');
        }

        if ($fee->isNegative()) {
            throw CashBankException::make('fee_invalid');
        }

        return [
            'to_branch_id' => $toBranch->id,
            'to_cash_bank_account_id' => $toAccount->id,
            'amount' => $amount,
            'fee' => $fee,
        ];
    }

    /**
     * Kas masuk boleh dengan pelanggan, kas keluar dengan supplier; keduanya opsional.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: Customer|null, 1: Supplier|null}
     */
    private function partner(CashTransactionType $type, array $data): array
    {
        if ($type === CashTransactionType::In && filled($data['customer_id'] ?? null)) {
            $customer = Customer::query()->find((int) $data['customer_id']);

            if ($customer === null || ! $customer->is_active) {
                throw CashBankException::make('customer_invalid');
            }

            return [$customer, null];
        }

        if ($type === CashTransactionType::Out && filled($data['supplier_id'] ?? null)) {
            $supplier = Supplier::query()->find((int) $data['supplier_id']);

            if ($supplier === null || ! $supplier->is_active) {
                throw CashBankException::make('supplier_invalid');
            }

            return [null, $supplier];
        }

        return [null, null];
    }

    private function text(mixed $value, int $max): ?string
    {
        return filled($value) ? mb_substr(trim((string) $value), 0, $max) : null;
    }
}

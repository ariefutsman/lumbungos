<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Actions;

use App\Domain\Purchasing\Exceptions\PurchasingException;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Purchasing\Services\PurchaseDocumentRules;
use App\Domain\Sales\Enums\AllocationKind;
use App\Domain\Sales\Enums\PaymentType;
use App\Models\User;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Simpan draft pembayaran ke supplier (PAY, PRD 7.3, D-077).
 *
 * - `amount`: uang yang dibayar dari kas/bank.
 * - `allocations`: [purchase_invoice_id, amount (utang yang dilunasi)]; boleh beberapa faktur dan sebagian.
 * - Jumlah alokasi tidak boleh melebihi uang dibayar; kelebihannya menjadi uang muka pembelian.
 */
final class SaveSupplierPaymentAction
{
    public function __construct(private readonly PurchaseDocumentRules $rules) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, array $data, ?SupplierPayment $payment = null): SupplierPayment
    {
        return DB::transaction(function () use ($actor, $data, $payment): SupplierPayment {
            if ($payment !== null) {
                $payment = $this->rules->lockDraft($payment);
                $this->rules->ensureBranch($actor, $payment->branch_id);
            }

            $date = $this->rules->date($data['date'] ?? null);
            $branch = $this->rules->branch($actor, $data['branch_id'] ?? null);
            $supplier = $this->rules->supplier($data['supplier_id'] ?? null);
            $cashAccount = $this->rules->cashAccount($actor, $data['cash_bank_account_id'] ?? null, $branch->id);
            $amount = $this->rules->money($data['amount'] ?? null);

            if (! $amount->isPositive()) {
                throw PurchasingException::make('amount_invalid');
            }

            $allocations = $this->allocations($actor, (array) ($data['allocations'] ?? []), $supplier->id, $date);

            if (Money::sum(array_column($allocations, 'amount'))->isGreaterThan($amount)) {
                throw PurchasingException::make('allocation_exceeds_amount');
            }

            $payment ??= new SupplierPayment;
            $payment->forceFill(['type' => PaymentType::Pay])->fill([
                'date' => $date,
                'branch_id' => $branch->id,
                'supplier_id' => $supplier->id,
                'cash_bank_account_id' => $cashAccount->id,
                'amount' => $amount,
                'reference' => filled($data['reference'] ?? null) ? (string) $data['reference'] : null,
                'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
            ])->save();

            $payment->allocations()->delete();

            foreach ($allocations as $row) {
                $payment->allocations()->create([
                    'kind' => AllocationKind::Payment,
                    'invoice_type' => (new PurchaseInvoice)->getMorphClass(),
                    'invoice_id' => $row['invoice']->id,
                    'date' => $date,
                    'amount' => $row['amount'],
                    'withholding' => '0',
                    'is_posted' => false,
                    'created_by' => $actor->id,
                ]);
            }

            return $payment->refresh();
        });
    }

    /**
     * @param  array<mixed>  $rows
     * @return list<array{invoice: PurchaseInvoice, amount: Money}>
     */
    private function allocations(User $actor, array $rows, int $supplierId, CarbonImmutable $date): array
    {
        $result = [];
        $seen = [];

        foreach ($rows as $row) {
            if (! is_array($row) || blank($row['purchase_invoice_id'] ?? null)) {
                continue;
            }

            $amount = $this->rules->money($row['amount'] ?? null);

            if ($amount->isZero()) {
                continue;
            }

            $invoice = PurchaseInvoice::query()->find((int) $row['purchase_invoice_id']);

            if ($invoice === null || ! $invoice->isPosted() || $invoice->supplier_id !== $supplierId || isset($seen[$invoice->id])) {
                throw PurchasingException::make('allocation_invoice_invalid');
            }

            $this->rules->ensureBranch($actor, $invoice->branch_id);
            $seen[$invoice->id] = true;

            if (! $amount->isPositive()) {
                throw PurchasingException::make('allocation_invalid', ['number' => $invoice->number]);
            }

            if ($amount->isGreaterThan($invoice->amount_due)) {
                throw PurchasingException::make('allocation_exceeds_due', ['number' => $invoice->number, 'due' => Rupiah::display($invoice->amount_due)]);
            }

            if ($date->lessThan($invoice->date)) {
                throw PurchasingException::make('allocation_date_invalid', ['number' => $invoice->number]);
            }

            $result[] = ['invoice' => $invoice, 'amount' => $amount];
        }

        return $result;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Sales\Actions;

use App\Domain\Sales\Enums\AllocationKind;
use App\Domain\Sales\Enums\PaymentType;
use App\Domain\Sales\Exceptions\SalesException;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Services\SalesDocumentRules;
use App\Models\User;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Simpan draft penerimaan pembayaran (RCV, PRD 7.2, D-059).
 *
 * - `amount`: uang yang diterima di kas/bank.
 * - `allocations`: [sales_invoice_id, amount (piutang yang dilunasi), withholding (PPh dipotong pelanggan)].
 * - Uang kas yang dipakai = Σ(amount − withholding) dan tidak boleh melebihi uang diterima; kelebihannya menjadi uang muka.
 */
final class SaveReceiptAction
{
    public function __construct(private readonly SalesDocumentRules $rules) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, array $data, ?Payment $payment = null): Payment
    {
        return DB::transaction(function () use ($actor, $data, $payment): Payment {
            if ($payment !== null) {
                $payment = $this->rules->lockDraft($payment);
                $this->rules->ensureBranch($actor, $payment->branch_id);
            }

            $date = $this->rules->date($data['date'] ?? null);
            $branch = $this->rules->branch($actor, $data['branch_id'] ?? null);
            $customer = $this->rules->customer($data['customer_id'] ?? null);
            $cashAccount = $this->rules->cashAccount($actor, $data['cash_bank_account_id'] ?? null, $branch->id);
            $amount = $this->rules->money($data['amount'] ?? null);

            if (! $amount->isPositive()) {
                throw SalesException::make('amount_invalid');
            }

            $allocations = $this->allocations($actor, (array) ($data['allocations'] ?? []), $customer->id, $date);
            $cashUsed = Money::sum(array_map(fn (array $row): Money => $row['amount']->minus($row['withholding']), $allocations));

            if ($cashUsed->isGreaterThan($amount)) {
                throw SalesException::make('allocation_exceeds_amount');
            }

            $payment ??= new Payment;
            $payment->forceFill(['type' => PaymentType::Receive])->fill([
                'date' => $date,
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'cash_bank_account_id' => $cashAccount->id,
                'amount' => $amount,
                'reference' => filled($data['reference'] ?? null) ? (string) $data['reference'] : null,
                'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
            ])->save();

            $payment->allocations()->delete();

            foreach ($allocations as $row) {
                $payment->allocations()->create([
                    'kind' => AllocationKind::Payment,
                    'invoice_type' => (new SalesInvoice)->getMorphClass(),
                    'invoice_id' => $row['invoice']->id,
                    'date' => $date,
                    'amount' => $row['amount'],
                    'withholding' => $row['withholding'],
                    'is_posted' => false,
                    'created_by' => $actor->id,
                ]);
            }

            return $payment->refresh();
        });
    }

    /**
     * @param  array<mixed>  $rows
     * @return list<array{invoice: SalesInvoice, amount: Money, withholding: Money}>
     */
    private function allocations(User $actor, array $rows, int $customerId, CarbonImmutable $date): array
    {
        $result = [];
        $seen = [];

        foreach ($rows as $row) {
            if (! is_array($row) || blank($row['sales_invoice_id'] ?? null)) {
                continue;
            }

            $amount = $this->rules->money($row['amount'] ?? null);
            $withholding = $this->rules->money($row['withholding'] ?? null);

            if ($amount->isZero() && $withholding->isZero()) {
                continue;
            }

            $invoice = SalesInvoice::query()->find((int) $row['sales_invoice_id']);

            if ($invoice === null || ! $invoice->isPosted() || $invoice->customer_id !== $customerId || isset($seen[$invoice->id])) {
                throw SalesException::make('allocation_invoice_invalid');
            }

            $this->rules->ensureBranch($actor, $invoice->branch_id);
            $seen[$invoice->id] = true;

            if (! $amount->isPositive() || $withholding->isGreaterThan($amount)) {
                throw SalesException::make('allocation_invalid', ['number' => $invoice->number]);
            }

            if ($amount->isGreaterThan($invoice->amount_due)) {
                throw SalesException::make('allocation_exceeds_due', ['number' => $invoice->number, 'due' => Rupiah::display($invoice->amount_due)]);
            }

            if ($date->lessThan($invoice->date)) {
                throw SalesException::make('allocation_date_invalid', ['number' => $invoice->number]);
            }

            $result[] = ['invoice' => $invoice, 'amount' => $amount, 'withholding' => $withholding];
        }

        return $result;
    }
}

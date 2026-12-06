<?php

declare(strict_types=1);

namespace App\Domain\Sales\Actions;

use App\Domain\Accounting\DTOs\JournalEntry;
use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Accounting\Support\JournalLines;
use App\Domain\Sales\Enums\AllocationKind;
use App\Domain\Sales\Exceptions\SalesException;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\PaymentAllocation;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Sales\Services\ReceivableService;
use App\Domain\Sales\Services\SalesAccounts;
use App\Domain\Sales\Services\SalesDocumentRules;
use App\Models\User;
use App\Support\Formatting\Rupiah;
use Illuminate\Support\Facades\DB;

/**
 * Alokasikan uang muka pelanggan ke faktur (PRD 7.7, D-059): sumber = sisa uang muka penerimaan pembayaran atau retur.
 * Jurnal pada tanggal alokasi: (D) Uang Muka Pelanggan, (K) Piutang.
 */
final class ApplyCustomerDepositAction
{
    public function __construct(
        private readonly SalesDocumentRules $rules,
        private readonly SalesAccounts $accounts,
        private readonly JournalService $journals,
        private readonly ReceivableService $receivables,
    ) {}

    /**
     * @param  array<string, mixed>  $data  date, sales_invoice_id, amount
     */
    public function execute(User $actor, Payment|SalesReturn $source, array $data): PaymentAllocation
    {
        return DB::transaction(function () use ($actor, $source, $data): PaymentAllocation {
            /** @var Payment|SalesReturn $source */
            $source = $source->newQuery()->lockForUpdate()->findOrFail($source->getKey());
            $this->rules->ensureBranch($actor, $source->branch_id);

            if (! $source->isPosted() || ! $source->deposit_remaining->isPositive()) {
                throw SalesException::make('deposit_unavailable');
            }

            /** @var SalesInvoice|null $invoice */
            $invoice = SalesInvoice::query()->lockForUpdate()->find((int) ($data['sales_invoice_id'] ?? 0));

            if ($invoice === null || ! $invoice->isPosted() || $invoice->customer_id !== $source->customer_id) {
                throw SalesException::make('allocation_invoice_invalid');
            }

            $this->rules->ensureBranch($actor, $invoice->branch_id);
            $this->receivables->refresh($invoice);

            $date = $this->rules->date($data['date'] ?? null);
            $this->rules->ensureOpenPeriod($date);
            $amount = $this->rules->money($data['amount'] ?? null);

            if ($date->lessThan($source->date)) {
                throw SalesException::make('deposit_date_invalid', ['source' => $source->number, 'date' => $source->date->format('d/m/Y')]);
            }

            if ($date->lessThan($invoice->date)) {
                throw SalesException::make('allocation_date_invalid', ['number' => $invoice->number]);
            }

            if (! $amount->isPositive() || $amount->isGreaterThan($source->deposit_remaining)) {
                throw SalesException::make('deposit_exceeds_remaining', ['remaining' => Rupiah::display($source->deposit_remaining)]);
            }

            if ($amount->isGreaterThan($invoice->amount_due)) {
                throw SalesException::make('allocation_exceeds_due', ['number' => $invoice->number, 'due' => Rupiah::display($invoice->amount_due)]);
            }

            $customer = $invoice->customer;
            $journal = $this->journals->record(new JournalEntry(
                date: $date,
                branchId: $invoice->branch_id,
                description: __('sales.journal.deposit', ['source' => $source->number, 'number' => $invoice->number, 'customer' => $customer->name]),
                origin: JournalOrigin::Document,
                lines: (new JournalLines)
                    ->debit($this->accounts->customerDeposit(), $amount, partner: $customer)
                    ->credit($this->accounts->receivable($customer), $amount, partner: $customer)
                    ->toArray(),
                reference: $source->number,
                source: $source,
            ));

            $allocation = PaymentAllocation::query()->create([
                'payment_id' => $source instanceof Payment ? $source->id : null,
                'sales_return_id' => $source instanceof SalesReturn ? $source->id : null,
                'kind' => AllocationKind::Deposit,
                'invoice_type' => $invoice->getMorphClass(),
                'invoice_id' => $invoice->id,
                'date' => $date,
                'amount' => $amount,
                'withholding' => '0',
                'journal_id' => $journal->id,
                'is_posted' => true,
                'created_by' => $actor->id,
            ]);

            $source->forceFill(['deposit_remaining' => $source->deposit_remaining->minus($amount)])->save();
            $this->receivables->refresh($invoice);

            return $allocation;
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Actions;

use App\Domain\Accounting\DTOs\JournalEntry;
use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Accounting\Support\JournalLines;
use App\Domain\Purchasing\Exceptions\PurchasingException;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Purchasing\Services\PayableService;
use App\Domain\Purchasing\Services\PurchaseAccounts;
use App\Domain\Purchasing\Services\PurchaseDocumentRules;
use App\Domain\Sales\Enums\AllocationKind;
use App\Domain\Sales\Models\PaymentAllocation;
use App\Models\User;
use App\Support\Formatting\Rupiah;
use Illuminate\Support\Facades\DB;

/**
 * Alokasikan uang muka pembelian ke faktur pembelian (PRD 7.7, D-077): sumber = sisa uang muka pembayaran atau retur.
 * Jurnal pada tanggal alokasi: (D) Utang Usaha, (K) Uang Muka Pembelian.
 */
final class ApplySupplierDepositAction
{
    public function __construct(
        private readonly PurchaseDocumentRules $rules,
        private readonly PurchaseAccounts $accounts,
        private readonly JournalService $journals,
        private readonly PayableService $payables,
    ) {}

    /**
     * @param  array<string, mixed>  $data  date, purchase_invoice_id, amount
     */
    public function execute(User $actor, SupplierPayment|PurchaseReturn $source, array $data): PaymentAllocation
    {
        return DB::transaction(function () use ($actor, $source, $data): PaymentAllocation {
            /** @var SupplierPayment|PurchaseReturn $source */
            $source = $source->newQuery()->lockForUpdate()->findOrFail($source->getKey());
            $this->rules->ensureBranch($actor, $source->branch_id);

            if (! $source->isPosted() || ! $source->deposit_remaining->isPositive()) {
                throw PurchasingException::make('deposit_unavailable');
            }

            /** @var PurchaseInvoice|null $invoice */
            $invoice = PurchaseInvoice::query()->lockForUpdate()->find((int) ($data['purchase_invoice_id'] ?? 0));

            if ($invoice === null || ! $invoice->isPosted() || $invoice->supplier_id !== $source->supplier_id) {
                throw PurchasingException::make('allocation_invoice_invalid');
            }

            $this->rules->ensureBranch($actor, $invoice->branch_id);
            $this->payables->refresh($invoice);

            $date = $this->rules->date($data['date'] ?? null);
            $this->rules->ensureOpenPeriod($date);
            $amount = $this->rules->money($data['amount'] ?? null);

            if ($date->lessThan($source->date)) {
                throw PurchasingException::make('deposit_date_invalid', ['source' => $source->number, 'date' => $source->date->format('d/m/Y')]);
            }

            if ($date->lessThan($invoice->date)) {
                throw PurchasingException::make('allocation_date_invalid', ['number' => $invoice->number]);
            }

            if (! $amount->isPositive() || $amount->isGreaterThan($source->deposit_remaining)) {
                throw PurchasingException::make('deposit_exceeds_remaining', ['remaining' => Rupiah::display($source->deposit_remaining)]);
            }

            if ($amount->isGreaterThan($invoice->amount_due)) {
                throw PurchasingException::make('allocation_exceeds_due', ['number' => $invoice->number, 'due' => Rupiah::display($invoice->amount_due)]);
            }

            $supplier = $invoice->supplier;
            $journal = $this->journals->record(new JournalEntry(
                date: $date,
                branchId: $invoice->branch_id,
                description: __('purchasing.journal.deposit', ['source' => $source->number, 'number' => $invoice->number, 'supplier' => $supplier->name]),
                origin: JournalOrigin::Document,
                lines: (new JournalLines)
                    ->debit($this->accounts->payable(), $amount, partner: $supplier)
                    ->credit($this->accounts->supplierDeposit(), $amount, partner: $supplier)
                    ->toArray(),
                reference: $source->number,
                source: $source,
            ));

            $allocation = PaymentAllocation::query()->create([
                'payment_id' => $source instanceof SupplierPayment ? $source->id : null,
                'purchase_return_id' => $source instanceof PurchaseReturn ? $source->id : null,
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
            $this->payables->refresh($invoice);

            return $allocation;
        });
    }
}

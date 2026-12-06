<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Actions;

use App\Domain\Accounting\DTOs\JournalEntry;
use App\Domain\Accounting\Enums\DocumentType;
use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Services\DocumentNumberService;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Accounting\Support\JournalLines;
use App\Domain\Purchasing\Exceptions\PurchasingException;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Purchasing\Services\PayableService;
use App\Domain\Purchasing\Services\PurchaseAccounts;
use App\Domain\Purchasing\Services\PurchaseDocumentRules;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Models\PaymentAllocation;
use App\Models\User;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;

/**
 * Posting pembayaran ke supplier (PRD 7.3, D-077).
 *
 * (D) Utang Usaha = utang dilunasi per faktur (cabang faktur); (D) Uang Muka Pembelian = kelebihan pembayaran;
 * (K) Kas/Bank = uang dibayar. Faktur dikunci agar dua pembayaran bersamaan tidak melunasi melebihi sisa utang.
 */
final class PostSupplierPaymentAction
{
    public function __construct(
        private readonly PurchaseDocumentRules $rules,
        private readonly PurchaseAccounts $accounts,
        private readonly DocumentNumberService $numbers,
        private readonly JournalService $journals,
        private readonly PayableService $payables,
    ) {}

    public function execute(User $actor, SupplierPayment $payment): SupplierPayment
    {
        return DB::transaction(function () use ($actor, $payment): SupplierPayment {
            $payment = $this->rules->lockDraft($payment);
            $this->rules->ensureBranch($actor, $payment->branch_id);
            $this->rules->ensureOpenPeriod($payment->date);
            $supplier = $this->rules->supplier($payment->supplier_id);
            $cashAccount = $this->rules->cashAccount($actor, $payment->cash_bank_account_id, $payment->branch_id);

            /** @var list<PaymentAllocation> $allocations */
            $allocations = $payment->allocations()->get()->all();
            $invoices = PurchaseInvoice::query()
                ->whereIn('id', array_map(fn (PaymentAllocation $allocation): int => $allocation->invoice_id, $allocations))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $lines = new JournalLines;
            $allocated = Money::zero();

            foreach ($allocations as $allocation) {
                /** @var PurchaseInvoice $invoice */
                $invoice = $this->payables->refresh($invoices->get($allocation->invoice_id));

                if ($allocation->amount->isGreaterThan($invoice->amount_due)) {
                    throw PurchasingException::make('allocation_exceeds_due', ['number' => $invoice->number, 'due' => Rupiah::display($invoice->amount_due)]);
                }

                $lines->debit($this->accounts->payable(), $allocation->amount, $invoice->branch_id, $supplier);
                $allocated = $allocated->plus($allocation->amount);
            }

            $deposit = $payment->amount->minus($allocated);

            if ($deposit->isNegative()) {
                throw PurchasingException::make('allocation_exceeds_amount');
            }

            $lines->debit($this->accounts->supplierDeposit(), $deposit, partner: $supplier)
                ->credit($cashAccount->account_id, $payment->amount);

            $payment->forceFill([
                'number' => $this->numbers->next(DocumentType::Payment, $payment->branch, $payment->date),
                'allocated_total' => $allocated,
                'withholding_total' => Money::zero(),
                'deposit_amount' => $deposit,
                'deposit_remaining' => $deposit,
            ])->save();

            $journal = $this->journals->record(new JournalEntry(
                date: $payment->date,
                branchId: $payment->branch_id,
                description: __('purchasing.journal.payment', ['number' => $payment->number, 'supplier' => $supplier->name]),
                origin: JournalOrigin::Document,
                lines: $lines->toArray(),
                reference: $payment->number,
                source: $payment,
            ));

            $payment->forceFill([
                'status' => SalesDocumentStatus::Posted,
                'journal_id' => $journal->id,
                'posted_at' => now(),
                'posted_by' => $actor->id,
            ])->save();

            $payment->allocations()->update(['is_posted' => true, 'journal_id' => $journal->id, 'date' => $payment->date]);

            foreach ($invoices as $invoice) {
                $this->payables->refresh($invoice);
            }

            return $payment->refresh();
        });
    }
}

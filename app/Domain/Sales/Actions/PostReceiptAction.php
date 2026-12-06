<?php

declare(strict_types=1);

namespace App\Domain\Sales\Actions;

use App\Domain\Accounting\DTOs\JournalEntry;
use App\Domain\Accounting\Enums\DocumentType;
use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Services\DocumentNumberService;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Accounting\Support\JournalLines;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Exceptions\SalesException;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\PaymentAllocation;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Services\ReceivableService;
use App\Domain\Sales\Services\SalesAccounts;
use App\Domain\Sales\Services\SalesDocumentRules;
use App\Models\User;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;

/**
 * Posting penerimaan pembayaran (PRD 7.2, D-056, D-059).
 *
 * (D) Kas/Bank = uang diterima; (D) Pajak Dibayar di Muka = PPh dipotong pelanggan;
 * (K) Piutang = total dilunasi per faktur (cabang faktur); (K) Uang Muka Pelanggan = kelebihan pembayaran.
 * Faktur dikunci (`lockForUpdate`) agar dua penerimaan bersamaan tidak melunasi melebihi sisa piutang.
 */
final class PostReceiptAction
{
    public function __construct(
        private readonly SalesDocumentRules $rules,
        private readonly SalesAccounts $accounts,
        private readonly DocumentNumberService $numbers,
        private readonly JournalService $journals,
        private readonly ReceivableService $receivables,
    ) {}

    public function execute(User $actor, Payment $payment): Payment
    {
        return DB::transaction(function () use ($actor, $payment): Payment {
            $payment = $this->rules->lockDraft($payment);
            $this->rules->ensureBranch($actor, $payment->branch_id);
            $this->rules->ensureOpenPeriod($payment->date);
            $customer = $this->rules->customer($payment->customer_id);
            $cashAccount = $this->rules->cashAccount($actor, $payment->cash_bank_account_id, $payment->branch_id);

            /** @var list<PaymentAllocation> $allocations */
            $allocations = $payment->allocations()->get()->all();
            $invoices = SalesInvoice::query()
                ->whereIn('id', array_map(fn (PaymentAllocation $allocation): int => $allocation->invoice_id, $allocations))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $lines = new JournalLines;
            $allocated = Money::zero();
            $withholding = Money::zero();

            foreach ($allocations as $allocation) {
                /** @var SalesInvoice $invoice */
                $invoice = $this->receivables->refresh($invoices->get($allocation->invoice_id));

                if ($allocation->amount->isGreaterThan($invoice->amount_due)) {
                    throw SalesException::make('allocation_exceeds_due', ['number' => $invoice->number, 'due' => Rupiah::display($invoice->amount_due)]);
                }

                $lines->credit($this->accounts->receivable($customer), $allocation->amount, $invoice->branch_id, $customer)
                    ->debit($this->accounts->prepaidWithholding($invoice->withholdingRate), $allocation->withholding);

                $allocated = $allocated->plus($allocation->amount);
                $withholding = $withholding->plus($allocation->withholding);
            }

            $deposit = $payment->amount->minus($allocated->minus($withholding));

            if ($deposit->isNegative()) {
                throw SalesException::make('allocation_exceeds_amount');
            }

            $lines->debit($cashAccount->account_id, $payment->amount)
                ->credit($this->accounts->customerDeposit(), $deposit, partner: $customer);

            $payment->forceFill([
                'number' => $this->numbers->next(DocumentType::Receipt, $payment->branch, $payment->date),
                'allocated_total' => $allocated,
                'withholding_total' => $withholding,
                'deposit_amount' => $deposit,
                'deposit_remaining' => $deposit,
            ])->save();

            $journal = $this->journals->record(new JournalEntry(
                date: $payment->date,
                branchId: $payment->branch_id,
                description: __('sales.journal.receipt', ['number' => $payment->number, 'customer' => $customer->name]),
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
                $this->receivables->refresh($invoice);
            }

            return $payment->refresh();
        });
    }
}

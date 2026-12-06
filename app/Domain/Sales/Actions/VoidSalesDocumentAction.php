<?php

declare(strict_types=1);

namespace App\Domain\Sales\Actions;

use App\Domain\Sales\Enums\AllocationKind;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\PaymentAllocation;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Sales\Services\ReceivableService;
use App\Domain\Shared\Services\DocumentVoider;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Void dokumen penjualan posted (PRD 8, D-087, D-088).
 *
 * - Faktur: ditolak bila masih ada penerimaan/alokasi uang muka atau retur posted. Stok barang kembali, jurnal dibalik.
 * - Retur: ditolak bila uang muka dari retur sudah dipakai. Stok keluar lagi, qty retur faktur dikurangi, piutang faktur dihitung ulang.
 * - Penerimaan: ditolak bila uang mukanya sudah dipakai. Alokasi pelunasan dibatalkan dan sisa piutang faktur dihitung ulang.
 */
final class VoidSalesDocumentAction
{
    public function __construct(
        private readonly DocumentVoider $voider,
        private readonly ReceivableService $receivables,
    ) {}

    public function execute(User $actor, SalesInvoice|SalesReturn|Payment $document, ?string $reason): SalesInvoice|SalesReturn|Payment
    {
        $reason = $this->voider->reason($reason);

        return DB::transaction(function () use ($actor, $document, $reason): SalesInvoice|SalesReturn|Payment {
            $document = $this->voider->lockPosted($document);

            match (true) {
                $document instanceof SalesInvoice => $this->voidInvoice($actor, $document, $reason),
                $document instanceof SalesReturn => $this->voidReturn($actor, $document, $reason),
                default => $this->voidReceipt($actor, $document, $reason),
            };

            return $document->refresh();
        });
    }

    private function voidInvoice(User $actor, SalesInvoice $invoice, string $reason): void
    {
        $this->voider->authorize($actor, [$invoice->branch_id]);
        $this->voider->ensureOpenPeriod($invoice->date);
        $this->voider->ensureInvoiceFree($invoice, $invoice->returns()->where('status', SalesDocumentStatus::Posted->value)->orderBy('id')->get());

        $this->voider->reverseStock($invoice);
        $this->voider->reverseJournals($invoice, $reason, $actor);
        $this->voider->markVoid($invoice, $reason, $actor);
    }

    private function voidReturn(User $actor, SalesReturn $return, string $reason): void
    {
        /** @var SalesInvoice $invoice */
        $invoice = SalesInvoice::query()->lockForUpdate()->findOrFail($return->sales_invoice_id);

        $this->voider->authorize($actor, [$return->branch_id, $invoice->branch_id]);
        $this->voider->ensureOpenPeriod($return->date);
        $this->voider->ensureDepositUnused($return, $return->credited_to_deposit);

        $this->voider->reverseStock($return);
        $this->voider->reverseJournals($return, $reason, $actor);

        foreach ($return->lines()->with('invoiceLine')->get() as $line) {
            $line->invoiceLine->update(['returned_quantity' => (string) BigDecimal::of((string) $line->invoiceLine->returned_quantity)->minus((string) $line->base_quantity)]);
        }

        $this->voider->markVoid($return, $reason, $actor);
        $this->receivables->refresh($invoice);
    }

    private function voidReceipt(User $actor, Payment $payment, string $reason): void
    {
        $allocations = $payment->allocations()
            ->where('kind', AllocationKind::Payment->value)
            ->where('is_posted', true)
            ->get();

        $invoices = SalesInvoice::query()
            ->whereIn('id', $allocations->pluck('invoice_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $this->voider->authorize($actor, [$payment->branch_id, ...$invoices->pluck('branch_id')->all()]);
        $this->voider->ensureOpenPeriod($payment->date);
        $this->voider->ensureDepositUnused($payment, $payment->deposit_amount);

        $this->voider->reverseJournals($payment, $reason, $actor);

        $allocations->each(fn (PaymentAllocation $allocation) => $allocation->forceFill([
            'is_posted' => false,
            'void_reason' => $reason,
            'voided_at' => now(),
            'voided_by' => $actor->id,
        ])->save());

        $this->voider->markVoid($payment, $reason, $actor);

        foreach ($invoices as $invoice) {
            $this->receivables->refresh($invoice);
        }
    }
}

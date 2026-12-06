<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Actions;

use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Purchasing\Services\PayableService;
use App\Domain\Sales\Enums\AllocationKind;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Models\PaymentAllocation;
use App\Domain\Shared\Services\DocumentVoider;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Void dokumen pembelian posted (PRD 8, D-087, D-088).
 *
 * - Faktur: ditolak bila masih ada pembayaran/alokasi uang muka atau retur posted. Barang keluar lagi (ditolak bila stok sudah terpakai), jurnal dibalik.
 * - Retur: ditolak bila uang muka dari retur sudah dipakai. Barang masuk kembali, qty retur faktur dikurangi, utang faktur dihitung ulang.
 * - Pembayaran: ditolak bila uang mukanya sudah dipakai. Alokasi pelunasan dibatalkan dan sisa utang faktur dihitung ulang.
 */
final class VoidPurchaseDocumentAction
{
    public function __construct(
        private readonly DocumentVoider $voider,
        private readonly PayableService $payables,
    ) {}

    public function execute(User $actor, PurchaseInvoice|PurchaseReturn|SupplierPayment $document, ?string $reason): PurchaseInvoice|PurchaseReturn|SupplierPayment
    {
        $reason = $this->voider->reason($reason);

        return DB::transaction(function () use ($actor, $document, $reason): PurchaseInvoice|PurchaseReturn|SupplierPayment {
            $document = $this->voider->lockPosted($document);

            match (true) {
                $document instanceof PurchaseInvoice => $this->voidInvoice($actor, $document, $reason),
                $document instanceof PurchaseReturn => $this->voidReturn($actor, $document, $reason),
                default => $this->voidPayment($actor, $document, $reason),
            };

            return $document->refresh();
        });
    }

    private function voidInvoice(User $actor, PurchaseInvoice $invoice, string $reason): void
    {
        $this->voider->authorize($actor, [$invoice->branch_id]);
        $this->voider->ensureOpenPeriod($invoice->date);
        $this->voider->ensureInvoiceFree($invoice, $invoice->returns()->where('status', SalesDocumentStatus::Posted->value)->orderBy('id')->get());

        $this->voider->reverseStock($invoice);
        $this->voider->reverseJournals($invoice, $reason, $actor);
        $this->voider->markVoid($invoice, $reason, $actor);
    }

    private function voidReturn(User $actor, PurchaseReturn $return, string $reason): void
    {
        /** @var PurchaseInvoice $invoice */
        $invoice = PurchaseInvoice::query()->lockForUpdate()->findOrFail($return->purchase_invoice_id);

        $this->voider->authorize($actor, [$return->branch_id, $invoice->branch_id]);
        $this->voider->ensureOpenPeriod($return->date);
        $this->voider->ensureDepositUnused($return, $return->debited_to_deposit);

        $this->voider->reverseStock($return);
        $this->voider->reverseJournals($return, $reason, $actor);

        foreach ($return->lines()->with('invoiceLine')->get() as $line) {
            $line->invoiceLine->update(['returned_quantity' => (string) BigDecimal::of((string) $line->invoiceLine->returned_quantity)->minus((string) $line->base_quantity)]);
        }

        $this->voider->markVoid($return, $reason, $actor);
        $this->payables->refresh($invoice);
    }

    private function voidPayment(User $actor, SupplierPayment $payment, string $reason): void
    {
        $allocations = $payment->allocations()
            ->where('kind', AllocationKind::Payment->value)
            ->where('is_posted', true)
            ->get();

        $invoices = PurchaseInvoice::query()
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
            $this->payables->refresh($invoice);
        }
    }
}

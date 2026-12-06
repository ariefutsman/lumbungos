<?php

declare(strict_types=1);

namespace App\Domain\Sales\Actions;

use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Services\PayableService;
use App\Domain\Sales\Enums\AllocationKind;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\PaymentAllocation;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Sales\Services\ReceivableService;
use App\Domain\Shared\Exceptions\VoidException;
use App\Domain\Shared\Services\DocumentVoider;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

/**
 * Void alokasi uang muka ke faktur (D-089), untuk pelanggan maupun supplier.
 * Jurnal alokasi dibalik bertanggal sama, sisa uang muka dokumen sumber dikembalikan, dan sisa faktur dihitung ulang.
 */
final class VoidDepositAllocationAction
{
    public function __construct(
        private readonly DocumentVoider $voider,
        private readonly ReceivableService $receivables,
        private readonly PayableService $payables,
    ) {}

    public function execute(User $actor, PaymentAllocation $allocation, ?string $reason): PaymentAllocation
    {
        $reason = $this->voider->reason($reason);

        return DB::transaction(function () use ($actor, $allocation, $reason): PaymentAllocation {
            /** @var PaymentAllocation $allocation */
            $allocation = PaymentAllocation::query()->lockForUpdate()->findOrFail($allocation->id);

            if ($allocation->kind !== AllocationKind::Deposit || ! $allocation->is_posted || $allocation->voided_at !== null) {
                throw VoidException::make('allocation_not_voidable');
            }

            $source = match (true) {
                $allocation->payment_id !== null => Payment::query()->lockForUpdate()->findOrFail($allocation->payment_id),
                $allocation->sales_return_id !== null => SalesReturn::query()->lockForUpdate()->findOrFail($allocation->sales_return_id),
                default => PurchaseReturn::query()->lockForUpdate()->findOrFail($allocation->purchase_return_id),
            };

            /** @var class-string<SalesInvoice|PurchaseInvoice> $class */
            $class = Relation::getMorphedModel($allocation->invoice_type) ?? $allocation->invoice_type;
            /** @var SalesInvoice|PurchaseInvoice $invoice */
            $invoice = $class::query()->lockForUpdate()->findOrFail($allocation->invoice_id);

            $this->voider->authorize($actor, [$source->branch_id, $invoice->branch_id]);
            $this->voider->ensureOpenPeriod($allocation->date);

            $this->voider->reverseJournal($allocation->journal_id, $reason, $actor);

            $allocation->forceFill([
                'is_posted' => false,
                'void_reason' => $reason,
                'voided_at' => now(),
                'voided_by' => $actor->id,
            ])->save();

            $source->forceFill(['deposit_remaining' => $source->deposit_remaining->plus($allocation->amount)])->save();

            if ($invoice instanceof SalesInvoice) {
                $this->receivables->refresh($invoice);
            } else {
                $this->payables->refresh($invoice);
            }

            return $allocation->refresh();
        });
    }
}

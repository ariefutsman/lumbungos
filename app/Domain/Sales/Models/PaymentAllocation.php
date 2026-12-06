<?php

declare(strict_types=1);

namespace App\Domain\Sales\Models;

use App\Domain\Accounting\Models\Journal;
use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Sales\Enums\AllocationKind;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Pelunasan faktur (PRD 7.7). `amount` = piutang yang dilunasi, termasuk `withholding` (PPh dipotong pelanggan).
 * Baris draft penerimaan disimpan dengan `is_posted = false` dan baru berpengaruh saat posting.
 *
 * @property int $id
 * @property int|null $payment_id
 * @property int|null $sales_return_id
 * @property int|null $purchase_return_id
 * @property AllocationKind $kind
 * @property string $invoice_type
 * @property int $invoice_id
 * @property CarbonImmutable $date
 * @property Money $amount
 * @property Money $withholding
 * @property int|null $journal_id
 * @property bool $is_posted
 * @property string|null $void_reason
 * @property Carbon|null $voided_at
 * @property int|null $voided_by
 */
class PaymentAllocation extends Model
{
    use BelongsToCompany;
    use LogsModelActivity;

    protected $fillable = [
        'payment_id',
        'sales_return_id',
        'purchase_return_id',
        'kind',
        'invoice_type',
        'invoice_id',
        'date',
        'amount',
        'withholding',
        'journal_id',
        'is_posted',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'kind' => AllocationKind::class,
            'date' => 'immutable_date',
            'amount' => MoneyCast::class,
            'withholding' => MoneyCast::class,
            'is_posted' => 'boolean',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function invoice(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<SalesReturn, $this>
     */
    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class);
    }

    /**
     * @return BelongsTo<PurchaseReturn, $this>
     */
    public function purchaseReturn(): BelongsTo
    {
        return $this->belongsTo(PurchaseReturn::class);
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }
}

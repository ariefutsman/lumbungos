<?php

declare(strict_types=1);

namespace App\Domain\Sales\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Sales\Concerns\IsSalesDocument;
use App\Domain\Sales\Enums\AllocationKind;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use App\Domain\Tenancy\Models\Warehouse;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Retur penjualan (SR, PRD 7.2), selalu merujuk faktur asal (D-061).
 *
 * @property int $id
 * @property string|null $number
 * @property CarbonImmutable $date
 * @property int $branch_id
 * @property int|null $warehouse_id
 * @property int $customer_id
 * @property int $sales_invoice_id
 * @property Money $dpp
 * @property Money $vat
 * @property Money $total
 * @property Money $credited_to_invoice
 * @property Money $credited_to_deposit
 * @property Money $deposit_remaining
 * @property SalesDocumentStatus $status
 * @property int|null $journal_id
 */
class SalesReturn extends Model
{
    use BelongsToCompany;
    use Blameable;
    use IsSalesDocument;
    use LogsModelActivity;

    protected $fillable = [
        'date',
        'branch_id',
        'warehouse_id',
        'customer_id',
        'sales_invoice_id',
        'notes',
        ...SalesInvoice::MONEY,
    ];

    protected $attributes = [
        'status' => 'draft',
        'credited_to_invoice' => '0.00',
        'credited_to_deposit' => '0.00',
        'deposit_remaining' => '0.00',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'status' => SalesDocumentStatus::class,
            'posted_at' => 'datetime',
            ...array_fill_keys([...SalesInvoice::MONEY, 'credited_to_invoice', 'credited_to_deposit', 'deposit_remaining'], MoneyCast::class),
        ];
    }

    /**
     * @return HasMany<SalesReturnLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SalesReturnLine::class)->orderBy('line_no');
    }

    /**
     * @return BelongsTo<SalesInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    /**
     * @return MorphMany<DocumentTax, $this>
     */
    public function taxes(): MorphMany
    {
        return $this->morphMany(DocumentTax::class, 'taxable');
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    /**
     * Alokasi uang muka dari dokumen ini ke faktur yang masih berlaku (bisa di-void, D-089).
     *
     * @return HasMany<PaymentAllocation, $this>
     */
    public function depositAllocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'sales_return_id')
            ->where('kind', AllocationKind::Deposit->value)
            ->where('is_posted', true)
            ->orderBy('id');
    }
}

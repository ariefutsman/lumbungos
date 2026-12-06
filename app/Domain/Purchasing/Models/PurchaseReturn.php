<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Purchasing\Concerns\IsPurchaseDocument;
use App\Domain\Sales\Enums\AllocationKind;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Models\DocumentTax;
use App\Domain\Sales\Models\PaymentAllocation;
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
 * Retur pembelian (PR, PRD 7.3), selalu merujuk faktur pembelian asal (D-075).
 *
 * @property int $id
 * @property int $company_id
 * @property string|null $number
 * @property CarbonImmutable $date
 * @property int $branch_id
 * @property int|null $warehouse_id
 * @property int $supplier_id
 * @property int $purchase_invoice_id
 * @property string|null $notes
 * @property Money $dpp
 * @property Money $vat
 * @property Money $total
 * @property Money $debited_to_invoice
 * @property Money $debited_to_deposit
 * @property Money $deposit_remaining
 * @property SalesDocumentStatus $status
 * @property int|null $journal_id
 * @property-read PurchaseInvoice $invoice
 */
class PurchaseReturn extends Model
{
    use BelongsToCompany;
    use Blameable;
    use IsPurchaseDocument;
    use LogsModelActivity;

    public const MONEY = ['dpp', 'vat', 'total'];

    protected $fillable = [
        'date',
        'branch_id',
        'warehouse_id',
        'supplier_id',
        'purchase_invoice_id',
        'notes',
        ...self::MONEY,
    ];

    protected $attributes = [
        'status' => 'draft',
        'debited_to_invoice' => '0.00',
        'debited_to_deposit' => '0.00',
        'deposit_remaining' => '0.00',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'status' => SalesDocumentStatus::class,
            'posted_at' => 'datetime',
            ...array_fill_keys([...self::MONEY, 'debited_to_invoice', 'debited_to_deposit', 'deposit_remaining'], MoneyCast::class),
        ];
    }

    /**
     * @return HasMany<PurchaseReturnLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseReturnLine::class)->orderBy('line_no');
    }

    /**
     * @return BelongsTo<PurchaseInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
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
        return $this->hasMany(PaymentAllocation::class, 'purchase_return_id')
            ->where('kind', AllocationKind::Deposit->value)
            ->where('is_posted', true)
            ->orderBy('id');
    }
}

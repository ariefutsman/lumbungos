<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Purchasing\Concerns\IsPurchaseDocument;
use App\Domain\Purchasing\Enums\PurchaseInvoiceKind;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Models\DocumentTax;
use App\Domain\Sales\Models\PaymentAllocation;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use App\Domain\Tenancy\Models\Warehouse;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Faktur pembelian (BILL, PRD 7.3): kredit atau saldo awal utang.
 *
 * `total` = DPP + PPN + biaya tambahan (tagihan supplier); `payable` = total − PPh yang dipotong perusahaan (utang ke supplier).
 *
 * @property int $id
 * @property int $company_id
 * @property string|null $number
 * @property PurchaseInvoiceKind $kind
 * @property CarbonImmutable $date
 * @property CarbonImmutable $due_date
 * @property int $branch_id
 * @property int|null $warehouse_id
 * @property int $supplier_id
 * @property int $payment_term_days
 * @property bool $prices_include_vat
 * @property int|null $vat_rate_id
 * @property int|null $withholding_rate_id
 * @property string|null $reference
 * @property string|null $tax_invoice_number
 * @property CarbonImmutable|null $tax_invoice_date
 * @property string|null $notes
 * @property Money $subtotal
 * @property Money $line_discount
 * @property Money $document_discount
 * @property Money $dpp
 * @property Money $vat_base
 * @property Money $vat
 * @property bool $vat_capitalized
 * @property Money $withholding_base
 * @property Money $withholding
 * @property Money $additional_cost
 * @property Money $total
 * @property Money $payable
 * @property Money $amount_paid
 * @property Money $amount_returned
 * @property Money $amount_due
 * @property PaymentStatus $payment_status
 * @property SalesDocumentStatus $status
 * @property int|null $journal_id
 * @property CarbonImmutable|null $posted_at
 * @property int|null $posted_by
 */
class PurchaseInvoice extends Model
{
    use BelongsToCompany;
    use Blameable;
    use IsPurchaseDocument;
    use LogsModelActivity;

    public const MONEY = ['subtotal', 'line_discount', 'document_discount', 'dpp', 'vat_base', 'vat', 'withholding_base', 'withholding', 'additional_cost', 'total', 'payable'];

    protected $fillable = [
        'kind',
        'date',
        'due_date',
        'branch_id',
        'warehouse_id',
        'supplier_id',
        'payment_term_days',
        'prices_include_vat',
        'vat_rate_id',
        'withholding_rate_id',
        'reference',
        'tax_invoice_number',
        'tax_invoice_date',
        'notes',
        'vat_capitalized',
        ...self::MONEY,
    ];

    protected $attributes = [
        'status' => 'draft',
        'payment_status' => 'unpaid',
        'amount_paid' => '0.00',
        'amount_returned' => '0.00',
        'amount_due' => '0.00',
    ];

    protected function casts(): array
    {
        return [
            'kind' => PurchaseInvoiceKind::class,
            'date' => 'immutable_date',
            'due_date' => 'immutable_date',
            'tax_invoice_date' => 'immutable_date',
            'prices_include_vat' => 'boolean',
            'vat_capitalized' => 'boolean',
            'status' => SalesDocumentStatus::class,
            'payment_status' => PaymentStatus::class,
            'posted_at' => 'datetime',
            ...array_fill_keys([...self::MONEY, 'amount_paid', 'amount_returned', 'amount_due'], MoneyCast::class),
        ];
    }

    /**
     * @return HasMany<PurchaseInvoiceLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseInvoiceLine::class)->orderBy('line_no');
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    /**
     * @return BelongsTo<TaxRate, $this>
     */
    public function vatRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class, 'vat_rate_id')->withTrashed();
    }

    /**
     * @return BelongsTo<TaxRate, $this>
     */
    public function withholdingRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class, 'withholding_rate_id')->withTrashed();
    }

    /**
     * @return HasMany<PaymentAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'invoice_id')->where('invoice_type', $this->getMorphClass());
    }

    /**
     * @return HasMany<PurchaseReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(PurchaseReturn::class);
    }

    /**
     * @return MorphMany<DocumentTax, $this>
     */
    public function taxes(): MorphMany
    {
        return $this->morphMany(DocumentTax::class, 'taxable');
    }

    public function isOverdue(?DateTimeInterface $today = null): bool
    {
        $today = CarbonImmutable::instance($today ?? now())->startOfDay();

        return $this->isPosted() && $this->amount_due->isPositive() && $this->due_date->lessThan($today);
    }
}

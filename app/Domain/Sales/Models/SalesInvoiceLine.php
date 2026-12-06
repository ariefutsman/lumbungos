<?php

declare(strict_types=1);

namespace App\Domain\Sales\Models;

use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $sales_invoice_id
 * @property int $line_no
 * @property int $product_id
 * @property int $unit_id
 * @property string $quantity
 * @property string $ratio
 * @property string $base_quantity
 * @property Money $unit_price
 * @property string|null $discount_percent
 * @property Money $discount
 * @property Money $amount
 * @property bool $is_vat_applicable
 * @property bool $is_withholding_applicable
 * @property Money $dpp
 * @property Money $vat_base
 * @property Money $vat
 * @property Money $withholding_base
 * @property Money $withholding
 * @property int|null $revenue_account_id
 * @property Money|null $cogs_amount
 * @property string $returned_quantity
 * @property string|null $notes
 */
class SalesInvoiceLine extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'sales_invoice_id',
        'line_no',
        'product_id',
        'unit_id',
        'quantity',
        'ratio',
        'base_quantity',
        'unit_price',
        'discount_percent',
        'discount',
        'amount',
        'is_vat_applicable',
        'is_withholding_applicable',
        'dpp',
        'vat_base',
        'vat',
        'withholding_base',
        'withholding',
        'revenue_account_id',
        'cogs_amount',
        'returned_quantity',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'ratio' => 'decimal:4',
            'base_quantity' => 'decimal:4',
            'returned_quantity' => 'decimal:4',
            'discount_percent' => 'decimal:4',
            'is_vat_applicable' => 'boolean',
            'is_withholding_applicable' => 'boolean',
            ...array_fill_keys(['unit_price', 'discount', 'amount', 'dpp', 'vat_base', 'vat', 'withholding_base', 'withholding', 'cogs_amount'], MoneyCast::class),
        ];
    }

    /**
     * @return BelongsTo<SalesInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withTrashed();
    }
}

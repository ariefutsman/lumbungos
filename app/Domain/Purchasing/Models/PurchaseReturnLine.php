<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Models;

use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $purchase_return_id
 * @property int $purchase_invoice_line_id
 * @property int $line_no
 * @property int $product_id
 * @property int $unit_id
 * @property string $quantity
 * @property string $ratio
 * @property string $base_quantity
 * @property Money $unit_price
 * @property Money $dpp
 * @property Money $vat
 * @property Money|null $cost_amount
 * @property string|null $notes
 * @property-read Product $product
 * @property-read Unit $unit
 * @property-read PurchaseInvoiceLine $invoiceLine
 * @property-read PurchaseReturn $purchaseReturn
 */
class PurchaseReturnLine extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'purchase_return_id',
        'purchase_invoice_line_id',
        'line_no',
        'product_id',
        'unit_id',
        'quantity',
        'ratio',
        'base_quantity',
        'unit_price',
        'dpp',
        'vat',
        'cost_amount',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'ratio' => 'decimal:4',
            'base_quantity' => 'decimal:4',
            ...array_fill_keys(['unit_price', 'dpp', 'vat', 'cost_amount'], MoneyCast::class),
        ];
    }

    /**
     * @return BelongsTo<PurchaseReturn, $this>
     */
    public function purchaseReturn(): BelongsTo
    {
        return $this->belongsTo(PurchaseReturn::class);
    }

    /**
     * @return BelongsTo<PurchaseInvoiceLine, $this>
     */
    public function invoiceLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoiceLine::class, 'purchase_invoice_line_id');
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

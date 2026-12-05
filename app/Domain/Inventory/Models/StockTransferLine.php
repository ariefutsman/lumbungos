<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $stock_transfer_id
 * @property int $line_no
 * @property int $product_id
 * @property int $unit_id
 * @property string $quantity
 * @property string $ratio
 * @property string $base_quantity
 * @property Money|null $total_cost
 * @property string|null $notes
 */
class StockTransferLine extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'stock_transfer_id',
        'line_no',
        'product_id',
        'unit_id',
        'quantity',
        'ratio',
        'base_quantity',
        'total_cost',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'ratio' => 'decimal:4',
            'base_quantity' => 'decimal:4',
            'total_cost' => MoneyCast::class,
        ];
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

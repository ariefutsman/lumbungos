<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Domain\Inventory\Enums\StockDirection;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $stock_adjustment_id
 * @property int $line_no
 * @property int $product_id
 * @property int $unit_id
 * @property StockDirection $direction
 * @property string $quantity
 * @property string $ratio
 * @property string $base_quantity
 * @property string|null $unit_cost
 * @property Money|null $total_cost
 * @property string|null $notes
 */
class StockAdjustmentLine extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'stock_adjustment_id',
        'line_no',
        'product_id',
        'unit_id',
        'direction',
        'quantity',
        'ratio',
        'base_quantity',
        'unit_cost',
        'total_cost',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'direction' => StockDirection::class,
            'quantity' => 'decimal:4',
            'ratio' => 'decimal:4',
            'base_quantity' => 'decimal:4',
            'unit_cost' => 'decimal:6',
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

<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Domain\Inventory\Enums\StockMovementType;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Models\Warehouse;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Satu baris ledger stok (PRD 7.6). Diurutkan per (tanggal, id) di setiap produk-gudang.
 * Hanya ditulis oleh InventoryService / AverageCostRecalculator.
 *
 * @property int $id
 * @property int $product_id
 * @property int $warehouse_id
 * @property int $branch_id
 * @property CarbonImmutable $date
 * @property StockMovementType $type
 * @property string $qty_in
 * @property string $qty_out
 * @property string $unit_cost
 * @property Money $total_cost
 * @property string $balance_qty
 * @property Money $balance_value
 * @property string $avg_cost
 * @property int|null $inventory_account_id
 * @property int|null $counter_account_id
 * @property int|null $counter_branch_id
 * @property int|null $paired_movement_id
 * @property int|null $reversed_movement_id
 */
class StockMovement extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'product_id',
        'warehouse_id',
        'branch_id',
        'date',
        'type',
        'qty_in',
        'qty_out',
        'unit_cost',
        'total_cost',
        'balance_qty',
        'balance_value',
        'avg_cost',
        'source_line_id',
        'inventory_account_id',
        'counter_account_id',
        'counter_branch_id',
        'paired_movement_id',
        'reversed_movement_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'type' => StockMovementType::class,
            'qty_in' => 'decimal:4',
            'qty_out' => 'decimal:4',
            'unit_cost' => 'decimal:6',
            'total_cost' => MoneyCast::class,
            'balance_qty' => 'decimal:4',
            'balance_value' => MoneyCast::class,
            'avg_cost' => 'decimal:6',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    /**
     * @return BelongsTo<StockMovement, $this>
     */
    public function pairedMovement(): BelongsTo
    {
        return $this->belongsTo(self::class, 'paired_movement_id');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function reversedMovement(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_movement_id');
    }

    public function isIncoming(): bool
    {
        return BigDecimal::of((string) $this->qty_in)->isPositive();
    }
}

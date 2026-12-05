<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Models\Warehouse;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saldo stok terkini per produk per gudang (cache dari ledger, PRD 7.6). Dikunci `lockForUpdate()` saat posting.
 *
 * @property int $id
 * @property int $product_id
 * @property int $warehouse_id
 * @property string $qty
 * @property string $avg_cost
 * @property Money $value
 */
class StockBalance extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'product_id',
        'warehouse_id',
        'qty',
        'avg_cost',
        'value',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:4',
            'avg_cost' => 'decimal:6',
            'value' => MoneyCast::class,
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
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }
}

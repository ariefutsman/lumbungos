<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Domain\Tenancy\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Baris opname dalam satuan dasar (D-050). `difference` dan `total_cost` bertanda (+ masuk, − keluar), diisi saat posting.
 *
 * @property int $id
 * @property int $stock_opname_id
 * @property int $line_no
 * @property int $product_id
 * @property string $system_quantity
 * @property string $physical_quantity
 * @property string|null $difference
 * @property string|null $unit_cost
 * @property string|null $total_cost
 * @property string|null $notes
 */
class StockOpnameLine extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'stock_opname_id',
        'line_no',
        'product_id',
        'system_quantity',
        'physical_quantity',
        'difference',
        'unit_cost',
        'total_cost',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'system_quantity' => 'decimal:4',
            'physical_quantity' => 'decimal:4',
            'difference' => 'decimal:4',
            'unit_cost' => 'decimal:6',
            'total_cost' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}

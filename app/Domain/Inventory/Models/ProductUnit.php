<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Konversi satuan produk: `ratio` = jumlah satuan dasar dalam satu satuan ini (PRD 7.1).
 *
 * @property int $id
 * @property int $product_id
 * @property int $unit_id
 * @property string $ratio
 */
class ProductUnit extends Model
{
    use BelongsToCompany;
    use Blameable;

    protected $fillable = [
        'product_id',
        'unit_id',
        'ratio',
    ];

    protected function casts(): array
    {
        return [
            'ratio' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Domain\Inventory\Enums\RecalculationStatus;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Antrean hitung ulang biaya rata-rata produk-gudang setelah transaksi mundur (PRD 7.6, D-046).
 *
 * @property int $id
 * @property int $company_id
 * @property int $product_id
 * @property int $warehouse_id
 * @property CarbonImmutable $from_date
 * @property RecalculationStatus $status
 * @property string|null $error
 * @property int $corrections_count
 */
class InventoryRecalculation extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'product_id',
        'warehouse_id',
        'from_date',
        'status',
        'error',
        'corrections_count',
        'started_at',
        'finished_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'from_date' => 'immutable_date',
            'status' => RecalculationStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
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

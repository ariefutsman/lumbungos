<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Inventory\Concerns\HasAccountOverrides;
use App\Domain\Inventory\Enums\ProductType;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Produk barang/jasa (PRD 7.1).
 *
 * @property int $id
 * @property string $sku
 * @property string $name
 * @property ProductType $type
 * @property int|null $category_id
 * @property int $base_unit_id
 * @property Money $sale_price
 * @property Money $last_purchase_price
 * @property bool $is_vat_applicable
 * @property string $min_stock
 * @property bool $is_active
 */
class Product extends Model
{
    use BelongsToCompany;
    use Blameable;
    use HasAccountOverrides;
    use LogsModelActivity;
    use SoftDeletes;

    protected $fillable = [
        'sku',
        'name',
        'type',
        'category_id',
        'base_unit_id',
        'sale_price',
        'last_purchase_price',
        'is_vat_applicable',
        'min_stock',
        'sales_account_id',
        'inventory_account_id',
        'cogs_account_id',
        'expense_account_id',
        'is_active',
        'description',
    ];

    protected $attributes = [
        'sale_price' => '0.00',
        'last_purchase_price' => '0.00',
        'is_vat_applicable' => true,
        'min_stock' => '0.0000',
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'type' => ProductType::class,
            'sale_price' => MoneyCast::class,
            'last_purchase_price' => MoneyCast::class,
            'is_vat_applicable' => 'boolean',
            'min_stock' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<ProductCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    /**
     * Semua satuan produk termasuk satuan dasar (rasio 1).
     *
     * @return HasMany<ProductUnit, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(ProductUnit::class);
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * @return HasMany<StockBalance, $this>
     */
    public function stockBalances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }

    public function label(): string
    {
        return "{$this->sku} · {$this->name}";
    }

    /**
     * Akun efektif untuk kolom override: produk → kategori → null (pakai akun default perusahaan).
     */
    public function resolveAccountId(string $column): ?int
    {
        return $this->getAttribute($column) ?? $this->category?->getAttribute($column);
    }

    /**
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Inventory\Enums\ProductType;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\ProductUnit;
use App\Domain\Tenancy\Models\Warehouse;
use App\Models\User;
use Brick\Math\BigDecimal;

/**
 * Pilihan form persediaan: gudang yang boleh diakses user, produk stok aktif, dan satuan per produk.
 */
final class InventoryOptions
{
    /**
     * @return array<int, string>
     */
    public static function warehouses(bool $activeOnly = true): array
    {
        /** @var User|null $user */
        $user = auth()->user();

        if ($user === null) {
            return [];
        }

        return Warehouse::query()
            ->accessibleBy($user)
            ->with('branch')
            ->when($activeOnly, fn ($query) => $query->where('is_active', true))
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (Warehouse $warehouse): array => [$warehouse->id => "{$warehouse->code} · {$warehouse->name} ({$warehouse->branch?->code})"])
            ->all();
    }

    public static function defaultWarehouse(): ?int
    {
        $ids = array_keys(self::warehouses());

        return $ids === [] ? null : (int) min($ids);
    }

    /**
     * @return array<int, string>
     */
    public static function products(bool $activeOnly = true): array
    {
        return Product::query()
            ->where('type', ProductType::Stock->value)
            ->when($activeOnly, fn ($query) => $query->active())
            ->orderBy('sku')
            ->get(['id', 'sku', 'name'])
            ->mapWithKeys(fn (Product $product): array => [$product->id => $product->label()])
            ->all();
    }

    /**
     * Satuan produk; satuan dasar lebih dulu, lalu rasio terkecil.
     *
     * @return array<int, string>
     */
    public static function units(mixed $productId): array
    {
        if (blank($productId)) {
            return [];
        }

        return ProductUnit::query()
            ->with('unit')
            ->where('product_id', (int) $productId)
            ->orderBy('ratio')
            ->get()
            ->mapWithKeys(fn (ProductUnit $unit): array => [
                $unit->unit_id => $unit->unit?->code.(BigDecimal::of((string) $unit->ratio)->isEqualTo(1) ? '' : ' (×'.QuantityInput::trim((string) $unit->ratio).')'),
            ])
            ->all();
    }

    public static function baseUnit(mixed $productId): ?int
    {
        return blank($productId) ? null : Product::query()->whereKey((int) $productId)->value('base_unit_id');
    }
}

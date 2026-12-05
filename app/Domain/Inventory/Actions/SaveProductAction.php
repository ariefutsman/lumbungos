<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Enums\ProductType;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\ProductCategory;
use App\Domain\Inventory\Models\ProductUnit;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Shared\Exceptions\MasterDataException;
use App\Domain\Shared\Support\AccountChoice;
use App\Domain\Shared\Support\MasterCode;
use App\Domain\Shared\Support\NumberInput;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Membuat/mengubah produk beserta konversi satuannya (PRD 7.1).
 *
 * - Satuan dasar selalu punya baris `product_units` dengan rasio 1 (D-040).
 * - `conversions`: daftar [unit_id, ratio] untuk satuan lain; rasio > 0, satuan tidak boleh ganda.
 * - Minimum stok hanya berarti untuk produk stok; produk non-stok/jasa disimpan 0.
 */
final class SaveProductAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?Product $product = null): Product
    {
        return DB::transaction(function () use ($data, $product): Product {
            $product ??= new Product;

            $type = ProductType::tryFrom((string) ($data['type'] ?? '')) ?? throw MasterDataException::make('product_type_required');
            $baseUnit = Unit::query()->find((int) ($data['base_unit_id'] ?? 0)) ?? throw MasterDataException::make('unit_invalid');
            $categoryId = blank($data['category_id'] ?? null) ? null : (ProductCategory::query()->find((int) $data['category_id'])?->id
                ?? throw MasterDataException::make('category_invalid'));

            $product->fill([
                'sku' => MasterCode::unique(Product::class, $data['sku'] ?? null, $product, 'sku'),
                'name' => MasterCode::required($data['name'] ?? null),
                'type' => $type,
                'category_id' => $categoryId,
                'base_unit_id' => $baseUnit->id,
                'sale_price' => $this->money($data['sale_price'] ?? null),
                'last_purchase_price' => $this->money($data['last_purchase_price'] ?? null),
                'is_vat_applicable' => (bool) ($data['is_vat_applicable'] ?? true),
                'min_stock' => $type->tracksStock() ? $this->quantity($data['min_stock'] ?? null, allowZero: true) : '0',
                'is_active' => (bool) ($data['is_active'] ?? true),
                'description' => MasterCode::text($data['description'] ?? null),
            ]);

            foreach (Product::ACCOUNT_OVERRIDES as $column) {
                $product->setAttribute($column, AccountChoice::validated($column, $data[$column] ?? null));
            }

            $product->save();

            $this->syncUnits($product, $baseUnit, $data['conversions'] ?? []);

            return $product;
        });
    }

    /**
     * @param  iterable<array<string, mixed>>  $conversions
     */
    private function syncUnits(Product $product, Unit $baseUnit, iterable $conversions): void
    {
        $ratios = [$baseUnit->id => '1'];

        foreach ($conversions as $row) {
            $unitId = (int) ($row['unit_id'] ?? 0);

            if ($unitId === 0 && blank($row['ratio'] ?? null)) {
                continue;
            }

            if (Unit::query()->whereKey($unitId)->doesntExist()) {
                throw MasterDataException::make('unit_invalid');
            }

            if (isset($ratios[$unitId])) {
                throw MasterDataException::make('unit_duplicate');
            }

            $ratios[$unitId] = $this->quantity($row['ratio'] ?? null, allowZero: false);
        }

        ProductUnit::query()->where('product_id', $product->id)->whereNotIn('unit_id', array_keys($ratios))->delete();

        foreach ($ratios as $unitId => $ratio) {
            ProductUnit::query()->updateOrCreate(
                ['product_id' => $product->id, 'unit_id' => $unitId],
                ['ratio' => $ratio],
            );
        }
    }

    private function money(mixed $value): Money
    {
        return NumberInput::money($value) ?? Money::zero();
    }

    private function quantity(mixed $value, bool $allowZero): string
    {
        $quantity = blank($value) ? BigDecimal::zero() : NumberInput::decimal($value, 4);

        if ($allowZero ? $quantity->isNegative() : ! $quantity->isPositive()) {
            throw MasterDataException::make($allowZero ? 'quantity_invalid' : 'ratio_invalid');
        }

        return (string) $quantity->toScale(4);
    }
}

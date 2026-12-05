<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Services;

use App\Domain\Inventory\Enums\ProductType;
use App\Domain\Inventory\Exceptions\InventoryException;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\ProductUnit;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Shared\Exceptions\MasterDataException;
use App\Domain\Shared\Support\NumberInput;
use App\Domain\Tenancy\Models\Warehouse;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Aturan bersama dokumen persediaan (PRD 7.6, D-051): gudang aktif & bisa diakses, periode terbuka,
 * hanya produk bertipe stok yang aktif, satuan dari konversi produk.
 */
final class StockDocumentRules
{
    public function __construct(
        private readonly BranchAccess $branchAccess,
        private readonly PeriodService $periods,
    ) {}

    public function date(mixed $value): CarbonImmutable
    {
        try {
            return CarbonImmutable::parse((string) $value)->startOfDay();
        } catch (Throwable) {
            throw InventoryException::make('date_invalid');
        }
    }

    public function warehouse(User $actor, mixed $warehouseId): Warehouse
    {
        $warehouse = Warehouse::query()->find((int) $warehouseId);

        if ($warehouse === null || ! $warehouse->is_active) {
            throw InventoryException::make('warehouse_invalid');
        }

        if (! $this->branchAccess->canAccessBranch($actor, $warehouse->branch_id)) {
            throw InventoryException::make('warehouse_forbidden', ['warehouse' => $warehouse->name]);
        }

        return $warehouse;
    }

    public function ensureOpenPeriod(CarbonImmutable $date): void
    {
        $this->periods->openPeriodFor($date);
    }

    public function product(mixed $productId): Product
    {
        $product = Product::query()->with('category')->find((int) $productId);

        if ($product === null || ! $product->is_active) {
            throw InventoryException::make('product_invalid');
        }

        if ($product->type !== ProductType::Stock) {
            throw InventoryException::make('product_not_stock', ['product' => $product->label()]);
        }

        return $product;
    }

    /**
     * Rasio satuan dari konversi produk (satuan dasar = 1).
     */
    public function ratio(Product $product, mixed $unitId): BigDecimal
    {
        $ratio = ProductUnit::query()->where('product_id', $product->id)->where('unit_id', (int) $unitId)->value('ratio');

        if ($ratio === null) {
            throw InventoryException::make('unit_invalid', ['product' => $product->label()]);
        }

        return BigDecimal::of((string) $ratio);
    }

    public function quantity(mixed $value, bool $allowZero = false): BigDecimal
    {
        try {
            $quantity = NumberInput::decimal($value, 4);
        } catch (MasterDataException) {
            throw InventoryException::make('quantity_invalid');
        }

        if (! $allowZero && ! $quantity->isPositive()) {
            throw InventoryException::make('quantity_invalid');
        }

        return $quantity;
    }

    public function cost(mixed $value): ?BigDecimal
    {
        if (blank($value)) {
            return null;
        }

        try {
            return NumberInput::decimal($value, 6);
        } catch (MasterDataException) {
            throw InventoryException::make('cost_invalid');
        }
    }

    /**
     * Kunci header dokumen lalu pastikan masih draft.
     *
     * @template T of Model
     *
     * @param  T  $document
     * @return T
     */
    public function lockDraft(Model $document): Model
    {
        /** @var T $locked */
        $locked = $document->newQuery()->lockForUpdate()->findOrFail($document->getKey());

        if (! $locked->isDraft()) {
            throw InventoryException::make('not_draft');
        }

        return $locked;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(mixed $lines): array
    {
        $rows = array_values(array_filter((array) $lines, fn (mixed $row): bool => is_array($row) && filled($row['product_id'] ?? null)));

        if ($rows === []) {
            throw InventoryException::make('lines_required');
        }

        return $rows;
    }
}

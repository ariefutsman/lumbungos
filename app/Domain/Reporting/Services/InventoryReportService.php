<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Inventory\Enums\ProductType;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\StockBalance;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Tenancy\Models\Warehouse;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Data laporan persediaan (PRD 12.2), dibatasi gudang di cabang yang boleh diakses user.
 */
final class InventoryReportService
{
    /**
     * @return list<int>
     */
    public function warehouseIds(User $user, ?int $warehouseId = null): array
    {
        return Warehouse::query()
            ->accessibleBy($user)
            ->when($warehouseId !== null, fn ($query) => $query->whereKey($warehouseId))
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Posisi stok per produk-gudang per tanggal (saldo mutasi terakhir ≤ tanggal).
     *
     * @param  list<int>  $warehouseIds
     * @return Collection<int, object{product_id: int, warehouse_id: int, balance_qty: string, balance_value: string}>
     */
    public function positionsAt(CarbonImmutable $asOf, array $warehouseIds): Collection
    {
        return StockMovement::query()
            ->whereIn('warehouse_id', $warehouseIds)
            ->where('date', '<=', $asOf->toDateString())
            ->selectRaw('DISTINCT ON (product_id, warehouse_id) product_id, warehouse_id, balance_qty, balance_value')
            ->orderBy('product_id')
            ->orderBy('warehouse_id')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->toBase()
            ->get()
            ->filter(fn (object $row): bool => ! BigDecimal::of((string) $row->balance_qty)->isZero() || ! BigDecimal::of((string) $row->balance_value)->isZero())
            ->values();
    }

    /**
     * Produk stok yang total qty di gudang yang boleh diakses di bawah stok minimum.
     *
     * @param  list<int>  $warehouseIds
     * @return list<array{product: Product, quantity: BigDecimal, minimum: BigDecimal, shortage: BigDecimal}>
     */
    public function belowMinimum(array $warehouseIds, ?int $limit = null): array
    {
        $quantities = StockBalance::query()
            ->whereIn('warehouse_id', $warehouseIds)
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(qty) AS qty')
            ->toBase()
            ->pluck('qty', 'product_id');

        $rows = [];

        $products = Product::query()
            ->with('baseUnit')
            ->where('type', ProductType::Stock->value)
            ->where('is_active', true)
            ->where('min_stock', '>', 0)
            ->orderBy('sku')
            ->get();

        foreach ($products as $product) {
            $quantity = BigDecimal::of((string) ($quantities[$product->id] ?? '0'));
            $minimum = BigDecimal::of((string) $product->min_stock);

            if ($quantity->isLessThan($minimum)) {
                $rows[] = ['product' => $product, 'quantity' => $quantity, 'minimum' => $minimum, 'shortage' => $minimum->minus($quantity)];
            }
        }

        usort($rows, fn (array $a, array $b): int => $b['shortage']->dividedBy($b['minimum'], 6, RoundingMode::HalfUp)
            ->compareTo($a['shortage']->dividedBy($a['minimum'], 6, RoundingMode::HalfUp)) ?: strcmp($a['product']->sku, $b['product']->sku));

        return $limit === null ? $rows : array_slice($rows, 0, $limit);
    }

    /**
     * Pergerakan stok per produk dalam rentang: saldo awal, masuk, keluar, saldo akhir (qty & nilai).
     *
     * @param  list<int>  $warehouseIds
     * @return array<int, array{opening_qty: BigDecimal, opening_value: BigDecimal, in_qty: BigDecimal, out_qty: BigDecimal, in_value: BigDecimal, out_value: BigDecimal, closing_qty: BigDecimal, closing_value: BigDecimal}>
     */
    public function movements(CarbonImmutable $from, CarbonImmutable $until, array $warehouseIds): array
    {
        $result = [];
        $blank = fn (): array => array_fill_keys(['opening_qty', 'opening_value', 'in_qty', 'out_qty', 'in_value', 'out_value', 'closing_qty', 'closing_value'], BigDecimal::zero());

        foreach ($this->positionsAt($from->subDay(), $warehouseIds) as $row) {
            $item = $result[(int) $row->product_id] ?? $blank();
            $item['opening_qty'] = $item['opening_qty']->plus((string) $row->balance_qty);
            $item['opening_value'] = $item['opening_value']->plus((string) $row->balance_value);
            $result[(int) $row->product_id] = $item;
        }

        $flows = StockMovement::query()
            ->whereIn('warehouse_id', $warehouseIds)
            ->whereBetween('date', [$from->toDateString(), $until->toDateString()])
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(qty_in) AS qty_in, SUM(qty_out) AS qty_out')
            ->selectRaw('SUM(CASE WHEN qty_in > 0 THEN total_cost ELSE 0 END) AS value_in')
            ->selectRaw('SUM(CASE WHEN qty_out > 0 THEN total_cost ELSE 0 END) AS value_out')
            ->toBase()
            ->get();

        foreach ($flows as $row) {
            $item = $result[(int) $row->product_id] ?? $blank();
            $item['in_qty'] = BigDecimal::of((string) $row->qty_in);
            $item['out_qty'] = BigDecimal::of((string) $row->qty_out);
            $item['in_value'] = BigDecimal::of((string) $row->value_in);
            $item['out_value'] = BigDecimal::of((string) $row->value_out);
            $result[(int) $row->product_id] = $item;
        }

        foreach ($this->positionsAt($until, $warehouseIds) as $row) {
            $item = $result[(int) $row->product_id] ?? $blank();
            $item['closing_qty'] = $item['closing_qty']->plus((string) $row->balance_qty);
            $item['closing_value'] = $item['closing_value']->plus((string) $row->balance_value);
            $result[(int) $row->product_id] = $item;
        }

        return $result;
    }
}

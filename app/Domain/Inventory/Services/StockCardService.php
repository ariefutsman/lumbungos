<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Services;

use App\Domain\Inventory\DTOs\StockState;
use App\Domain\Inventory\Models\StockMovement;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Kartu stok per produk-gudang (PRD 7.6): saldo awal, mutasi berurutan dengan saldo berjalan dari ledger, saldo akhir.
 */
final class StockCardService
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @return array{opening: StockState, rows: LengthAwarePaginator<int, StockMovement>, closing: StockState}
     */
    public function card(int $productId, int $warehouseId, CarbonImmutable $from, CarbonImmutable $until, int $perPage = 50, int $page = 1): array
    {
        $rows = StockMovement::query()
            ->with('source')
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->whereBetween('date', [$from->toDateString(), $until->toDateString()])
            ->orderBy('date')
            ->orderBy('id')
            ->paginate($perPage, page: $page);

        return [
            'opening' => $this->inventory->stateAt($productId, $warehouseId, $from->subDay()),
            'rows' => $rows,
            'closing' => $this->inventory->stateAt($productId, $warehouseId, $until),
        ];
    }
}

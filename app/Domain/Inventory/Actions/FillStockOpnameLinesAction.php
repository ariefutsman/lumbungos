<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Enums\ProductType;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Inventory\Services\StockDocumentRules;
use App\Models\User;

/**
 * "Isi stok sistem" pada form opname (D-049): baris yang sudah ada diisi stok sistemnya per tanggal opname,
 * lalu ditambah semua produk stok aktif yang bersaldo di gudang tersebut. Qty fisik awal = stok sistem.
 */
final class FillStockOpnameLinesAction
{
    public function __construct(
        private readonly StockDocumentRules $rules,
        private readonly InventoryService $inventory,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    public function execute(User $actor, mixed $warehouseId, mixed $date, array $lines = []): array
    {
        $warehouse = $this->rules->warehouse($actor, $warehouseId);
        $date = $this->rules->date($date);

        $rows = [];

        foreach ($lines as $line) {
            if (filled($line['product_id'] ?? null)) {
                $rows[(int) $line['product_id']] = $line;
            }
        }

        $stocked = Product::query()
            ->active()
            ->where('type', ProductType::Stock->value)
            ->whereHas('stockMovements', fn ($query) => $query->where('warehouse_id', $warehouse->id)->where('date', '<=', $date->toDateString()))
            ->orderBy('sku')
            ->pluck('id');

        foreach ($stocked as $productId) {
            $rows[$productId] ??= ['product_id' => $productId];
        }

        $result = [];

        foreach ($rows as $productId => $row) {
            $system = (string) $this->inventory->stateAt($productId, $warehouse->id, $date)->qty;

            $result[] = [
                'product_id' => $productId,
                'system_quantity' => $system,
                'physical_quantity' => blank($row['physical_quantity'] ?? null) ? $system : $row['physical_quantity'],
                'unit_cost' => $row['unit_cost'] ?? null,
                'notes' => $row['notes'] ?? null,
            ];
        }

        return $result;
    }
}

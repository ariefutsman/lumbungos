<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Domain\Inventory\Actions\PostStockAdjustmentAction;
use App\Domain\Inventory\Actions\PostStockTransferAction;
use App\Domain\Inventory\Actions\SaveProductAction;
use App\Domain\Inventory\Actions\SaveStockAdjustmentAction;
use App\Domain\Inventory\Actions\SaveStockTransferAction;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Tenancy\Models\Warehouse;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Models\User;

/**
 * Bantuan test persediaan: produk stok, gudang, dan mutasi lewat dokumen resmi (penyesuaian/transfer).
 */
trait InteractsWithInventory
{
    protected function unitId(string $code): int
    {
        return (int) Unit::query()->where('code', $code)->valueOrFail('id');
    }

    protected function warehouseId(string $code = 'UTAMA'): int
    {
        return (int) Warehouse::query()->where('code', $code)->valueOrFail('id');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function stockProduct(string $sku = 'BRG-01', array $overrides = []): Product
    {
        return app(SaveProductAction::class)->execute([
            'sku' => $sku,
            'name' => 'Barang '.$sku,
            'type' => 'stock',
            'base_unit_id' => $this->unitId('PCS'),
            'conversions' => [['unit_id' => $this->unitId('BOX'), 'ratio' => '10']],
            ...$overrides,
        ]);
    }

    protected function actor(): User
    {
        /** @var User */
        return auth()->user() ?? $this->ownerOf(app(CurrentCompany::class)->getOrFail());
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    protected function adjust(string $date, array $lines, ?int $warehouseId = null, string $kind = 'adjustment'): StockAdjustment
    {
        $draft = app(SaveStockAdjustmentAction::class)->execute($this->actor(), [
            'kind' => $kind,
            'date' => $date,
            'warehouse_id' => $warehouseId ?? $this->warehouseId(),
            'lines' => array_map(fn (array $line): array => ['unit_id' => $this->unitId('PCS'), ...$line], $lines),
        ]);

        return app(PostStockAdjustmentAction::class)->execute($this->actor(), $draft);
    }

    protected function stockIn(Product $product, string $date, string $quantity, ?string $unitCost, ?int $warehouseId = null): StockAdjustment
    {
        return $this->adjust($date, [['product_id' => $product->id, 'direction' => 'in', 'quantity' => $quantity, 'unit_cost' => $unitCost]], $warehouseId);
    }

    protected function stockOut(Product $product, string $date, string $quantity, ?int $warehouseId = null): StockAdjustment
    {
        return $this->adjust($date, [['product_id' => $product->id, 'direction' => 'out', 'quantity' => $quantity]], $warehouseId);
    }

    protected function transfer(Product $product, string $date, string $quantity, int $from, int $to): StockTransfer
    {
        $draft = app(SaveStockTransferAction::class)->execute($this->actor(), [
            'date' => $date,
            'warehouse_id' => $from,
            'to_warehouse_id' => $to,
            'lines' => [['product_id' => $product->id, 'unit_id' => $this->unitId('PCS'), 'quantity' => $quantity]],
        ]);

        return app(PostStockTransferAction::class)->execute($this->actor(), $draft);
    }

    /**
     * @return array{qty: string, value: string, avg: string}
     */
    protected function stock(Product $product, ?int $warehouseId = null): array
    {
        $state = app(InventoryService::class)->current($product->id, $warehouseId ?? $this->warehouseId());

        return ['qty' => (string) $state->qty, 'value' => $state->value->toDecimalString(), 'avg' => (string) $state->avgCost];
    }
}

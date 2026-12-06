<?php

declare(strict_types=1);

namespace App\Domain\Inventory\DTOs;

use App\Domain\Inventory\Enums\StockMovementType;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu mutasi yang akan dicatat oleh InventoryService.
 *
 * - `quantity`: qty dalam satuan dasar (> 0).
 * - Barang masuk: `totalCost` (nilai tetap) atau `unitCost` per satuan dasar.
 * - `counterAccountId` / `counterBranchId`: akun & cabang lawan untuk jurnal (null = tanpa jurnal, mis. transfer satu cabang).
 * - `reversedMovementId`: mutasi asli yang dibalik oleh void (D-090).
 */
final readonly class StockEntry
{
    public function __construct(
        public int $productId,
        public int $warehouseId,
        public int $branchId,
        public CarbonImmutable $date,
        public StockMovementType $type,
        public BigDecimal $quantity,
        public Model $source,
        public ?int $sourceLineId = null,
        public ?BigDecimal $unitCost = null,
        public ?Money $totalCost = null,
        public ?int $inventoryAccountId = null,
        public ?int $counterAccountId = null,
        public ?int $counterBranchId = null,
        public ?int $pairedMovementId = null,
        public ?int $reversedMovementId = null,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Services;

use App\Domain\Inventory\DTOs\StockEntry;
use App\Domain\Inventory\DTOs\StockState;
use App\Domain\Inventory\Enums\RecalculationStatus;
use App\Domain\Inventory\Enums\StockMovementType;
use App\Domain\Inventory\Exceptions\InventoryException;
use App\Domain\Inventory\Jobs\RecalculateAverageCostJob;
use App\Domain\Inventory\Models\InventoryRecalculation;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\StockBalance;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Support\Money\Money;
use App\Support\Quantity\Decimal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya jalan mencatat mutasi stok (PRD 7.6).
 *
 * - Setiap mutasi mengunci baris `stock_balances` produk-gudang dengan `lockForUpdate()` di dalam transaksi,
 *   sehingga dua transaksi bersamaan tidak bisa membuat stok minus.
 * - Mutasi dihitung terhadap posisi stok pada tanggalnya. Bila ada mutasi bertanggal lebih baru (transaksi mundur),
 *   cek stok minus juga memakai saldo sesudahnya, lalu biaya dihitung ulang oleh job antrean (D-046).
 */
final class InventoryService
{
    public function __construct(
        private readonly InventorySettingsService $settings,
        private readonly CurrentCompany $currentCompany,
    ) {}

    /**
     * Kunci baris saldo beberapa produk-gudang sekaligus, urut id produk lalu gudang (mencegah deadlock).
     *
     * @param  list<array{0: int, 1: int}>  $pairs  [product_id, warehouse_id]
     */
    public function lockBalances(array $pairs): void
    {
        $pairs = array_values(array_unique(array_map(fn (array $pair): string => $pair[0].':'.$pair[1], $pairs)));
        sort($pairs, SORT_NATURAL);

        foreach ($pairs as $pair) {
            [$productId, $warehouseId] = array_map('intval', explode(':', $pair));
            $this->lockBalance($productId, $warehouseId);
        }
    }

    public function lockBalance(int $productId, int $warehouseId): StockBalance
    {
        DB::table('stock_balances')->insertOrIgnore([
            'company_id' => $this->currentCompany->getOrFail()->getKey(),
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        /** @var StockBalance */
        return StockBalance::query()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function receive(StockEntry $entry): StockMovement
    {
        $this->ensureQuantity($entry->quantity);

        return DB::transaction(function () use ($entry): StockMovement {
            $balance = $this->lockBalance($entry->productId, $entry->warehouseId);
            $backdated = $this->hasLaterMovements($entry->productId, $entry->warehouseId, $entry->date);
            $previous = $backdated ? $this->stateAt($entry->productId, $entry->warehouseId, $entry->date) : $this->stateOf($balance);

            $total = $entry->totalCost ?? Money::of($entry->quantity->multipliedBy($entry->unitCost ?? BigDecimal::zero())->toScale(Money::SCALE, RoundingMode::HalfUp));

            if ($total->isNegative()) {
                throw InventoryException::make('cost_invalid');
            }

            $next = AverageCost::in($previous, $entry->quantity, $total);
            $movement = $this->write($entry, $next, qtyIn: $entry->quantity, unitCost: AverageCost::unitCost($entry->quantity, $total), total: $total);

            $this->applyToBalance($balance, $backdated, $next, $entry->quantity, $total, $entry);

            return $movement;
        });
    }

    public function issue(StockEntry $entry): StockMovement
    {
        $this->ensureQuantity($entry->quantity);

        return DB::transaction(function () use ($entry): StockMovement {
            $balance = $this->lockBalance($entry->productId, $entry->warehouseId);
            $backdated = $this->hasLaterMovements($entry->productId, $entry->warehouseId, $entry->date);
            $previous = $backdated ? $this->stateAt($entry->productId, $entry->warehouseId, $entry->date) : $this->stateOf($balance);

            if (! $this->settings->allowsNegativeStock()) {
                $this->ensureAvailable($entry, $previous, $backdated);
            }

            [$cost, $next] = AverageCost::out($previous, $entry->quantity);
            $movement = $this->write($entry, $next, qtyOut: $entry->quantity, unitCost: $previous->avgCost, total: $cost);

            $this->applyToBalance($balance, $backdated, $next, $entry->quantity->negated(), $cost->negated(), $entry);

            return $movement;
        });
    }

    /**
     * Membalik mutasi dokumen yang di-void (D-090): mutasi baru bertipe `void` bertanggal sama, arah berlawanan,
     * dan bernilai sama persis dengan mutasi aslinya, sehingga qty & nilai kembali seperti sebelum dokumen ada.
     * Pembalik barang masuk ditolak bila stoknya sudah terpakai (kecuali stok minus diizinkan).
     */
    public function reverse(StockMovement $original): StockMovement
    {
        return DB::transaction(function () use ($original): StockMovement {
            $balance = $this->lockBalance($original->product_id, $original->warehouse_id);
            $original = StockMovement::query()->lockForUpdate()->findOrFail($original->getKey());

            if ($original->type === StockMovementType::Void || StockMovement::query()->where('reversed_movement_id', $original->id)->exists()) {
                throw InventoryException::make('movement_already_reversed');
            }

            $incoming = $original->isIncoming();
            $quantity = Decimal::qty((string) ($incoming ? $original->qty_in : $original->qty_out));
            $total = $original->total_cost;

            $entry = new StockEntry(
                productId: $original->product_id,
                warehouseId: $original->warehouse_id,
                branchId: $original->branch_id,
                date: $original->date,
                type: StockMovementType::Void,
                quantity: $quantity,
                source: $original->source ?? $original,
                sourceLineId: $original->source_line_id,
                totalCost: $total,
                inventoryAccountId: $original->inventory_account_id,
                counterAccountId: $original->counter_account_id,
                counterBranchId: $original->counter_branch_id,
                reversedMovementId: $original->id,
            );

            $backdated = $this->hasLaterMovements($entry->productId, $entry->warehouseId, $entry->date);
            $previous = $backdated ? $this->stateAt($entry->productId, $entry->warehouseId, $entry->date) : $this->stateOf($balance);

            if ($incoming) {
                if (! $this->settings->allowsNegativeStock()) {
                    $this->ensureAvailable($entry, $previous, $backdated);
                }

                $next = AverageCost::outAt($previous, $quantity, $total);
                $movement = $this->write($entry, $next, unitCost: AverageCost::unitCost($quantity, $total), total: $total, qtyOut: $quantity);
                $this->applyToBalance($balance, $backdated, $next, $quantity->negated(), $total->negated(), $entry);

                return $movement;
            }

            $next = AverageCost::in($previous, $quantity, $total);
            $movement = $this->write($entry, $next, unitCost: AverageCost::unitCost($quantity, $total), total: $total, qtyIn: $quantity);
            $this->applyToBalance($balance, $backdated, $next, $quantity, $total, $entry);

            return $movement;
        });
    }

    /**
     * Posisi stok pada akhir tanggal tertentu (dari ledger).
     */
    public function stateAt(int $productId, int $warehouseId, DateTimeInterface $date): StockState
    {
        $last = StockMovement::query()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('date', '<=', $date->format('Y-m-d'))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->first();

        return $last === null ? StockState::empty() : StockState::of($last->balance_qty, $last->balance_value, $last->avg_cost);
    }

    /**
     * Posisi stok terkini (dari cache `stock_balances`).
     */
    public function current(int $productId, int $warehouseId): StockState
    {
        $balance = StockBalance::query()->where('product_id', $productId)->where('warehouse_id', $warehouseId)->first();

        return $balance === null ? StockState::empty() : $this->stateOf($balance);
    }

    public function hasLaterMovements(int $productId, int $warehouseId, DateTimeInterface $date): bool
    {
        return StockMovement::query()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('date', '>', $date->format('Y-m-d'))
            ->exists();
    }

    private function stateOf(StockBalance $balance): StockState
    {
        return StockState::of($balance->qty, $balance->value, $balance->avg_cost);
    }

    private function ensureQuantity(BigDecimal $quantity): void
    {
        if (! $quantity->isPositive() || $quantity->stripTrailingZeros()->getScale() > Decimal::QTY_SCALE) {
            throw InventoryException::make('quantity_invalid');
        }
    }

    private function ensureAvailable(StockEntry $entry, StockState $previous, bool $backdated): void
    {
        $product = Product::query()->withTrashed()->find($entry->productId);

        if ($previous->qty->minus($entry->quantity)->isNegative()) {
            throw InventoryException::make('insufficient_stock', [
                'product' => $product?->label(),
                'available' => Decimal::display($previous->qty),
                'date' => $entry->date->format('d/m/Y'),
            ]);
        }

        if (! $backdated) {
            return;
        }

        // Pasangan mutasi asli + pembalik void (bertanggal sama) saling meniadakan, jadi saldo di antaranya diabaikan (D-090).
        $lowest = StockMovement::query()
            ->where('product_id', $entry->productId)
            ->where('warehouse_id', $entry->warehouseId)
            ->where('date', '>', $entry->date->format('Y-m-d'))
            ->whereNull('reversed_movement_id')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('stock_movements AS reversal')
                ->whereColumn('reversal.reversed_movement_id', 'stock_movements.id'))
            ->min('balance_qty');

        if ($lowest !== null && Decimal::qty((string) $lowest)->minus($entry->quantity)->isNegative()) {
            throw InventoryException::make('insufficient_later_stock', [
                'product' => $product?->label(),
                'available' => Decimal::display((string) $lowest),
            ]);
        }
    }

    private function write(StockEntry $entry, StockState $next, BigDecimal $unitCost, Money $total, ?BigDecimal $qtyIn = null, ?BigDecimal $qtyOut = null): StockMovement
    {
        $movement = new StockMovement([
            'product_id' => $entry->productId,
            'warehouse_id' => $entry->warehouseId,
            'branch_id' => $entry->branchId,
            'date' => $entry->date,
            'type' => $entry->type,
            'qty_in' => (string) Decimal::qty($qtyIn ?? 0),
            'qty_out' => (string) Decimal::qty($qtyOut ?? 0),
            'unit_cost' => (string) Decimal::cost($unitCost),
            'total_cost' => $total,
            'balance_qty' => (string) $next->qty,
            'balance_value' => $next->value,
            'avg_cost' => (string) $next->avgCost,
            'source_line_id' => $entry->sourceLineId,
            'inventory_account_id' => $entry->inventoryAccountId,
            'counter_account_id' => $entry->counterAccountId,
            'counter_branch_id' => $entry->counterBranchId,
            'paired_movement_id' => $entry->pairedMovementId,
            'reversed_movement_id' => $entry->reversedMovementId,
            'created_by' => auth()->id(),
        ]);
        $movement->source()->associate($entry->source);
        $movement->save();

        return $movement;
    }

    /**
     * Mutasi biasa: saldo = posisi baru. Mutasi mundur: qty & nilai ditambahkan, lalu biaya dihitung ulang oleh job.
     */
    private function applyToBalance(StockBalance $balance, bool $backdated, StockState $next, BigDecimal $qtyDelta, Money $valueDelta, StockEntry $entry): void
    {
        if (! $backdated) {
            $balance->fill([
                'qty' => (string) $next->qty,
                'avg_cost' => (string) $next->avgCost,
                'value' => $next->value,
            ])->save();

            return;
        }

        $balance->fill([
            'qty' => (string) Decimal::qty(Decimal::of((string) $balance->qty)->plus($qtyDelta)),
            'value' => $balance->value->plus($valueDelta),
        ])->save();

        $this->scheduleRecalculation($entry->productId, $entry->warehouseId, $entry->date);
    }

    public function scheduleRecalculation(int $productId, int $warehouseId, DateTimeInterface $from): InventoryRecalculation
    {
        $pending = InventoryRecalculation::query()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('status', RecalculationStatus::Pending->value)
            ->lockForUpdate()
            ->first();

        if ($pending !== null) {
            if ($from->format('Y-m-d') < $pending->from_date->toDateString()) {
                $pending->update(['from_date' => $from->format('Y-m-d')]);
            }

            return $pending;
        }

        $recalculation = InventoryRecalculation::query()->create([
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'from_date' => $from->format('Y-m-d'),
            'status' => RecalculationStatus::Pending,
            'created_by' => auth()->id(),
        ]);

        RecalculateAverageCostJob::dispatch($this->currentCompany->getOrFail()->getKey(), $recalculation->id)->afterCommit();

        return $recalculation;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Services;

use App\Domain\Inventory\Enums\RecalculationStatus;
use App\Domain\Inventory\Enums\StockMovementType;
use App\Domain\Inventory\Models\InventoryRecalculation;
use App\Domain\Inventory\Models\StockMovement;
use App\Support\Money\Money;
use App\Support\Quantity\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Hitung ulang biaya rata-rata setelah transaksi mundur (PRD 7.6, D-046).
 *
 * 1. Semua mutasi produk-gudang sejak `from_date` dihitung ulang berurutan (tanggal, id).
 * 2. Biaya barang keluar yang berubah dicatat sebagai selisih; transfer masuk mengikuti biaya transfer keluarnya,
 *    sehingga gudang tujuan ikut dihitung ulang (berantai). Mutasi pembalik void mengikuti nilai mutasi aslinya (D-090).
 * 3. Selisih dibukukan sebagai jurnal koreksi per dokumen asal, bertanggal sama dengan mutasinya (periode harus terbuka).
 * Semuanya dalam satu transaksi; bila gagal, tidak ada yang berubah dan status antrean menjadi `failed`.
 */
final class AverageCostRecalculator
{
    private const MAX_STEPS = 500;

    public function __construct(private readonly InventoryService $inventory) {}

    public function run(InventoryRecalculation $recalculation): void
    {
        $recalculation->update(['status' => RecalculationStatus::Running, 'started_at' => now(), 'error' => null]);

        try {
            $corrections = DB::transaction(fn (): int => $this->recalculate(
                $recalculation->product_id,
                $recalculation->warehouse_id,
                $recalculation->from_date,
            ));
        } catch (Throwable $exception) {
            $recalculation->update(['status' => RecalculationStatus::Failed, 'error' => $exception->getMessage(), 'finished_at' => now()]);

            activity('inventory')
                ->performedOn($recalculation)
                ->withProperties(['error' => $exception->getMessage()])
                ->log(__('inventory.recalculation.failed_log'));

            return;
        }

        $recalculation->update(['status' => RecalculationStatus::Done, 'corrections_count' => $corrections, 'finished_at' => now()]);

        activity('inventory')
            ->performedOn($recalculation)
            ->withProperties([
                'product_id' => $recalculation->product_id,
                'warehouse_id' => $recalculation->warehouse_id,
                'from_date' => $recalculation->from_date->toDateString(),
                'corrections' => $corrections,
            ])
            ->log(__('inventory.recalculation.done_log'));
    }

    /**
     * @return int Jumlah jurnal koreksi yang dibuat.
     */
    public function recalculate(int $productId, int $warehouseId, CarbonImmutable $from): int
    {
        /** @var list<array{0: int, 1: int, 2: CarbonImmutable}> $queue */
        $queue = [[$productId, $warehouseId, $from]];
        /** @var array<int, array{movement: StockMovement, delta: Money}> $deltas */
        $deltas = [];
        $steps = 0;

        while ($queue !== [] && $steps++ < self::MAX_STEPS) {
            [$product, $warehouse, $date] = array_shift($queue);

            foreach ($this->replay($product, $warehouse, $date, $deltas) as $next) {
                $queue[] = $next;
            }
        }

        return $this->bookCorrections($deltas);
    }

    /**
     * @param  array<int, array{movement: StockMovement, delta: Money}>  $deltas
     * @return list<array{0: int, 1: int, 2: CarbonImmutable}> Gudang tujuan transfer yang harus ikut dihitung ulang.
     */
    private function replay(int $productId, int $warehouseId, CarbonImmutable $from, array &$deltas): array
    {
        $balance = $this->inventory->lockBalance($productId, $warehouseId);
        $state = $this->inventory->stateAt($productId, $warehouseId, $from->subDay());
        $cascade = [];

        /** @var Collection<int, StockMovement> $movements */
        $movements = StockMovement::query()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('date', '>=', $from->toDateString())
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        foreach ($movements as $movement) {
            $old = $movement->total_cost;

            if ($movement->isIncoming()) {
                $quantity = Decimal::qty((string) $movement->qty_in);
                $total = match (true) {
                    $movement->reversed_movement_id !== null => $this->mirrored($movement),
                    $movement->type === StockMovementType::TransferIn && $movement->paired_movement_id !== null => StockMovement::query()->findOrFail($movement->paired_movement_id)->total_cost,
                    default => $old,
                };

                $state = AverageCost::in($state, $quantity, $total);
                $movement->unit_cost = (string) AverageCost::unitCost($quantity, $total);
            } else {
                $quantity = Decimal::qty((string) $movement->qty_out);

                if ($movement->reversed_movement_id !== null) {
                    $total = $this->mirrored($movement);
                    $state = AverageCost::outAt($state, $quantity, $total);
                    $movement->unit_cost = (string) AverageCost::unitCost($quantity, $total);
                } else {
                    $unitCost = $state->avgCost;
                    [$total, $state] = AverageCost::out($state, $quantity);
                    $movement->unit_cost = (string) $unitCost;
                }

                if (! $total->isEqualTo($old)) {
                    $previous = $deltas[$movement->id]['delta'] ?? Money::zero();
                    $deltas[$movement->id] = ['movement' => $movement, 'delta' => $previous->plus($total->minus($old))];

                    if ($movement->type === StockMovementType::TransferOut) {
                        $pair = StockMovement::query()->where('paired_movement_id', $movement->id)->first();

                        if ($pair !== null) {
                            $cascade[] = [$pair->product_id, $pair->warehouse_id, $pair->date];
                        }
                    }
                }
            }

            // Pembalik void barang keluar (masuk kembali) mengikuti biaya baru mutasi aslinya: selisihnya ikut dijurnal
            // sehingga koreksi dokumen yang di-void saling meniadakan (D-090).
            if ($movement->isIncoming() && $movement->reversed_movement_id !== null && ! $total->isEqualTo($old)) {
                $previous = $deltas[$movement->id]['delta'] ?? Money::zero();
                $deltas[$movement->id] = ['movement' => $movement, 'delta' => $previous->plus($total->minus($old))];
            }

            $movement->total_cost = $total;
            $movement->balance_qty = (string) $state->qty;
            $movement->balance_value = $state->value;
            $movement->avg_cost = (string) $state->avgCost;

            if ($movement->isDirty()) {
                $movement->save();
            }
        }

        $balance->fill([
            'qty' => (string) $state->qty,
            'avg_cost' => (string) $state->avgCost,
            'value' => $state->value,
        ])->save();

        return $cascade;
    }

    /**
     * Mutasi pembalik void bernilai sama dengan mutasi aslinya (yang sudah dihitung ulang lebih dulu karena urut tanggal, id).
     */
    private function mirrored(StockMovement $movement): Money
    {
        return StockMovement::query()->findOrFail($movement->reversed_movement_id)->total_cost;
    }

    /**
     * Satu jurnal koreksi per dokumen asal.
     *
     * @param  array<int, array{movement: StockMovement, delta: Money}>  $deltas
     */
    private function bookCorrections(array $deltas): int
    {
        $count = 0;

        $groups = collect($deltas)->groupBy(fn (array $row): string => $row['movement']->source_type.'#'.$row['movement']->source_id);

        foreach ($groups as $rows) {
            /** @var StockMovement $first */
            $first = $rows->first()['movement'];
            $builder = StockJournalBuilder::make();

            foreach ($rows as $row) {
                $builder->add($row['movement'], $row['delta']);
            }

            $source = $first->loadMissing('source')->source;
            $number = $source?->getAttribute('number');

            $journal = $builder->record(
                date: $first->date,
                branchId: $first->branch_id,
                description: __('inventory.recalculation.journal_description', ['number' => $number]),
                source: $source ?? $first,
                reference: $number,
            );

            $count += $journal === null ? 0 : 1;
        }

        return $count;
    }
}

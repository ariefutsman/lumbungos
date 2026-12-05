<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Enums\StockAdjustmentKind;
use App\Domain\Inventory\Enums\StockDirection;
use App\Domain\Inventory\Exceptions\InventoryException;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Services\StockDocumentRules;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Simpan draft penyesuaian stok / saldo awal stok (PRD 7.6 & 7.8).
 *
 * Baris: product_id, unit_id, direction (in/out), quantity, unit_cost (per satuan yang dipilih, opsional), notes.
 * Saldo awal stok selalu barang masuk dan wajib berbiaya (D-044).
 */
final class SaveStockAdjustmentAction
{
    public function __construct(private readonly StockDocumentRules $rules) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, array $data, ?StockAdjustment $adjustment = null): StockAdjustment
    {
        return DB::transaction(function () use ($actor, $data, $adjustment): StockAdjustment {
            if ($adjustment !== null) {
                $adjustment = $this->rules->lockDraft($adjustment);
                $this->rules->warehouse($actor, $adjustment->warehouse_id);
            }

            $kind = $adjustment?->kind ?? StockAdjustmentKind::tryFrom((string) ($data['kind'] ?? '')) ?? StockAdjustmentKind::Adjustment;
            $warehouse = $this->rules->warehouse($actor, $data['warehouse_id'] ?? null);
            $date = $this->rules->date($data['date'] ?? null);

            $lines = [];

            foreach ($this->rules->rows($data['lines'] ?? []) as $index => $row) {
                $product = $this->rules->product($row['product_id']);
                $ratio = $this->rules->ratio($product, $row['unit_id'] ?? null);
                $quantity = $this->rules->quantity($row['quantity'] ?? null);
                $direction = $kind === StockAdjustmentKind::Opening
                    ? StockDirection::In
                    : (StockDirection::tryFrom((string) ($row['direction'] ?? '')) ?? throw InventoryException::make('direction_invalid'));
                $unitCost = $direction === StockDirection::In ? $this->rules->cost($row['unit_cost'] ?? null) : null;

                if ($kind === StockAdjustmentKind::Opening && $unitCost === null) {
                    throw InventoryException::make('cost_required', ['product' => $product->label()]);
                }

                $lines[] = [
                    'line_no' => $index + 1,
                    'product_id' => $product->id,
                    'unit_id' => (int) $row['unit_id'],
                    'direction' => $direction,
                    'quantity' => (string) $quantity,
                    'ratio' => (string) $ratio,
                    'base_quantity' => (string) $quantity->multipliedBy($ratio)->toScale(4),
                    'unit_cost' => $unitCost === null ? null : (string) $unitCost->toScale(6),
                    'total_cost' => null,
                    'notes' => filled($row['notes'] ?? null) ? (string) $row['notes'] : null,
                ];
            }

            $adjustment ??= new StockAdjustment(['kind' => $kind]);
            $adjustment->fill([
                'date' => $date,
                'branch_id' => $warehouse->branch_id,
                'warehouse_id' => $warehouse->id,
                'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
            ])->save();

            $adjustment->lines()->delete();
            $adjustment->lines()->createMany($lines);

            return $adjustment->refresh();
        });
    }
}

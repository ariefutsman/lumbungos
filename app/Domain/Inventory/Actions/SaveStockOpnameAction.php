<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Exceptions\InventoryException;
use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Inventory\Services\StockDocumentRules;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Simpan draft stok opname (PRD 7.6). Qty dalam satuan dasar (D-050).
 *
 * Baris: product_id, system_quantity (informasi, dihitung ulang saat posting), physical_quantity, unit_cost (opsional), notes.
 */
final class SaveStockOpnameAction
{
    public function __construct(private readonly StockDocumentRules $rules) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, array $data, ?StockOpname $opname = null): StockOpname
    {
        return DB::transaction(function () use ($actor, $data, $opname): StockOpname {
            if ($opname !== null) {
                $opname = $this->rules->lockDraft($opname);
                $this->rules->warehouse($actor, $opname->warehouse_id);
            }

            $warehouse = $this->rules->warehouse($actor, $data['warehouse_id'] ?? null);
            $date = $this->rules->date($data['date'] ?? null);

            $lines = [];
            $seen = [];

            foreach ($this->rules->rows($data['lines'] ?? []) as $index => $row) {
                $product = $this->rules->product($row['product_id']);

                if (isset($seen[$product->id])) {
                    throw InventoryException::make('product_duplicate', ['product' => $product->label()]);
                }

                $seen[$product->id] = true;
                $unitCost = $this->rules->cost($row['unit_cost'] ?? null);

                $lines[] = [
                    'line_no' => $index + 1,
                    'product_id' => $product->id,
                    'system_quantity' => (string) (blank($row['system_quantity'] ?? null) ? '0.0000' : $this->signed($row['system_quantity'])),
                    'physical_quantity' => (string) $this->rules->quantity($row['physical_quantity'] ?? null, allowZero: true),
                    'difference' => null,
                    'unit_cost' => $unitCost === null ? null : (string) $unitCost->toScale(6),
                    'total_cost' => null,
                    'notes' => filled($row['notes'] ?? null) ? (string) $row['notes'] : null,
                ];
            }

            $opname ??= new StockOpname;
            $opname->fill([
                'date' => $date,
                'branch_id' => $warehouse->branch_id,
                'warehouse_id' => $warehouse->id,
                'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
            ])->save();

            $opname->lines()->delete();
            $opname->lines()->createMany($lines);

            return $opname->refresh();
        });
    }

    /**
     * Stok sistem bisa minus bila stok minus diizinkan.
     */
    private function signed(mixed $value): string
    {
        $value = trim((string) $value);
        $negative = str_starts_with($value, '-');
        $quantity = $this->rules->quantity(ltrim($value, '-'), allowZero: true);

        return (string) ($negative ? $quantity->negated() : $quantity);
    }
}

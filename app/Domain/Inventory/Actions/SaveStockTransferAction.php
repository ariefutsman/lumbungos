<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Exceptions\InventoryException;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Inventory\Services\StockDocumentRules;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Simpan draft transfer stok (PRD 7.6). User harus punya akses ke cabang gudang asal dan tujuan (D-053).
 *
 * Baris: product_id, unit_id, quantity, notes.
 */
final class SaveStockTransferAction
{
    public function __construct(private readonly StockDocumentRules $rules) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, array $data, ?StockTransfer $transfer = null): StockTransfer
    {
        return DB::transaction(function () use ($actor, $data, $transfer): StockTransfer {
            if ($transfer !== null) {
                $transfer = $this->rules->lockDraft($transfer);
                $this->rules->warehouse($actor, $transfer->warehouse_id);
                $this->rules->warehouse($actor, $transfer->to_warehouse_id);
            }

            $from = $this->rules->warehouse($actor, $data['warehouse_id'] ?? null);
            $to = $this->rules->warehouse($actor, $data['to_warehouse_id'] ?? null);
            $date = $this->rules->date($data['date'] ?? null);

            if ($from->id === $to->id) {
                throw InventoryException::make('same_warehouse');
            }

            $lines = [];

            foreach ($this->rules->rows($data['lines'] ?? []) as $index => $row) {
                $product = $this->rules->product($row['product_id']);
                $ratio = $this->rules->ratio($product, $row['unit_id'] ?? null);
                $quantity = $this->rules->quantity($row['quantity'] ?? null);

                $lines[] = [
                    'line_no' => $index + 1,
                    'product_id' => $product->id,
                    'unit_id' => (int) $row['unit_id'],
                    'quantity' => (string) $quantity,
                    'ratio' => (string) $ratio,
                    'base_quantity' => (string) $quantity->multipliedBy($ratio)->toScale(4),
                    'total_cost' => null,
                    'notes' => filled($row['notes'] ?? null) ? (string) $row['notes'] : null,
                ];
            }

            $transfer ??= new StockTransfer;
            $transfer->fill([
                'date' => $date,
                'branch_id' => $from->branch_id,
                'warehouse_id' => $from->id,
                'to_branch_id' => $to->branch_id,
                'to_warehouse_id' => $to->id,
                'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
            ])->save();

            $transfer->lines()->delete();
            $transfer->lines()->createMany($lines);

            return $transfer->refresh();
        });
    }
}

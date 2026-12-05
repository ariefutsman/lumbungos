<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use App\Domain\Accounting\Enums\DocumentType;
use App\Domain\Accounting\Services\DocumentNumberService;
use App\Domain\Inventory\DTOs\StockEntry;
use App\Domain\Inventory\Enums\StockAdjustmentKind;
use App\Domain\Inventory\Enums\StockDirection;
use App\Domain\Inventory\Enums\StockDocumentStatus;
use App\Domain\Inventory\Exceptions\InventoryException;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockAdjustmentLine;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Inventory\Services\StockAccounts;
use App\Domain\Inventory\Services\StockDocumentRules;
use App\Domain\Inventory\Services\StockJournalBuilder;
use App\Models\User;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Posting penyesuaian stok / saldo awal stok (PRD 7.6 & 7.8).
 *
 * - Masuk: biaya = qty × biaya per satuan; bila kosong memakai biaya rata-rata pada tanggal dokumen (D-048).
 * - Keluar: biaya rata-rata.
 * - Jurnal: Persediaan vs Selisih Persediaan, atau vs Saldo Awal Ekuitas untuk saldo awal stok.
 */
final class PostStockAdjustmentAction
{
    public function __construct(
        private readonly StockDocumentRules $rules,
        private readonly InventoryService $inventory,
        private readonly StockAccounts $accounts,
        private readonly DocumentNumberService $numbers,
    ) {}

    public function execute(User $actor, StockAdjustment $adjustment): StockAdjustment
    {
        return DB::transaction(function () use ($actor, $adjustment): StockAdjustment {
            $adjustment = $this->rules->lockDraft($adjustment);
            $warehouse = $this->rules->warehouse($actor, $adjustment->warehouse_id);
            $this->rules->ensureOpenPeriod($adjustment->date);

            /** @var list<StockAdjustmentLine> $lines */
            $lines = $adjustment->lines()->get()->all();

            if ($lines === []) {
                throw InventoryException::make('lines_required');
            }

            $products = [];

            foreach ($lines as $line) {
                $products[$line->id] = $this->rules->product($line->product_id);
            }

            $this->inventory->lockBalances(array_map(fn (StockAdjustmentLine $line): array => [$line->product_id, $warehouse->id], $lines));

            $adjustment->number = $this->numbers->next(DocumentType::StockAdjustment, $warehouse->branch, $adjustment->date);
            $adjustment->save();

            $counter = $adjustment->kind === StockAdjustmentKind::Opening ? $this->accounts->openingEquity() : $this->accounts->adjustment();
            $journal = StockJournalBuilder::make();

            foreach ($lines as $line) {
                $product = $products[$line->id];
                $quantity = BigDecimal::of((string) $line->base_quantity);
                $total = null;

                if ($line->direction === StockDirection::In) {
                    $total = $this->incomingTotal($line, $adjustment, $product->label());
                }

                $entry = new StockEntry(
                    productId: $product->id,
                    warehouseId: $warehouse->id,
                    branchId: $warehouse->branch_id,
                    date: $adjustment->date,
                    type: $adjustment->kind->movementType(),
                    quantity: $quantity,
                    source: $adjustment,
                    sourceLineId: $line->id,
                    totalCost: $total,
                    inventoryAccountId: $this->accounts->inventory($product),
                    counterAccountId: $counter,
                );

                $movement = $line->direction === StockDirection::In ? $this->inventory->receive($entry) : $this->inventory->issue($entry);

                $line->update(['total_cost' => $movement->total_cost]);
                $journal->add($movement, $movement->total_cost);
            }

            $record = $journal->record(
                date: $adjustment->date,
                branchId: $adjustment->branch_id,
                description: __('inventory.journal.'.$adjustment->kind->value, ['number' => $adjustment->number]),
                source: $adjustment,
                reference: $adjustment->number,
            );

            $adjustment->forceFill([
                'status' => StockDocumentStatus::Posted,
                'journal_id' => $record?->id,
                'posted_at' => now(),
                'posted_by' => $actor->id,
            ])->save();

            return $adjustment->refresh();
        });
    }

    private function incomingTotal(StockAdjustmentLine $line, StockAdjustment $adjustment, string $label): Money
    {
        if ($line->unit_cost !== null) {
            return Money::of(BigDecimal::of((string) $line->quantity)->multipliedBy((string) $line->unit_cost)->toScale(Money::SCALE, RoundingMode::HalfUp));
        }

        $state = $this->inventory->stateAt($line->product_id, $adjustment->warehouse_id, $adjustment->date);

        if ($state->avgCost->isZero()) {
            throw InventoryException::make('cost_required', ['product' => $label]);
        }

        return Money::of(BigDecimal::of((string) $line->base_quantity)->multipliedBy($state->avgCost)->toScale(Money::SCALE, RoundingMode::HalfUp));
    }
}

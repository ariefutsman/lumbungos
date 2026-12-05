<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use App\Domain\Accounting\Enums\DocumentType;
use App\Domain\Accounting\Services\DocumentNumberService;
use App\Domain\Inventory\DTOs\StockEntry;
use App\Domain\Inventory\Enums\StockDocumentStatus;
use App\Domain\Inventory\Enums\StockMovementType;
use App\Domain\Inventory\Exceptions\InventoryException;
use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Inventory\Models\StockOpnameLine;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Inventory\Services\StockAccounts;
use App\Domain\Inventory\Services\StockDocumentRules;
use App\Domain\Inventory\Services\StockJournalBuilder;
use App\Models\User;
use App\Support\Money\Money;
use App\Support\Quantity\Decimal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Posting stok opname (PRD 7.6, D-049): stok sistem dihitung ulang per tanggal opname, selisih fisik − sistem
 * dibukukan sebagai penyesuaian (lebih = masuk, kurang = keluar) dengan biaya rata-rata.
 * Jurnal: Persediaan vs Selisih Persediaan.
 */
final class PostStockOpnameAction
{
    public function __construct(
        private readonly StockDocumentRules $rules,
        private readonly InventoryService $inventory,
        private readonly StockAccounts $accounts,
        private readonly DocumentNumberService $numbers,
    ) {}

    public function execute(User $actor, StockOpname $opname): StockOpname
    {
        return DB::transaction(function () use ($actor, $opname): StockOpname {
            $opname = $this->rules->lockDraft($opname);
            $warehouse = $this->rules->warehouse($actor, $opname->warehouse_id);
            $this->rules->ensureOpenPeriod($opname->date);

            /** @var list<StockOpnameLine> $lines */
            $lines = $opname->lines()->get()->all();

            if ($lines === []) {
                throw InventoryException::make('lines_required');
            }

            $products = [];

            foreach ($lines as $line) {
                $products[$line->id] = $this->rules->product($line->product_id);
            }

            $this->inventory->lockBalances(array_map(fn (StockOpnameLine $line): array => [$line->product_id, $warehouse->id], $lines));

            $opname->number = $this->numbers->next(DocumentType::StockOpname, $warehouse->branch, $opname->date);
            $opname->save();

            $counter = $this->accounts->adjustment();
            $journal = StockJournalBuilder::make();

            foreach ($lines as $line) {
                $product = $products[$line->id];
                $state = $this->inventory->stateAt($product->id, $warehouse->id, $opname->date);
                $difference = Decimal::qty((string) $line->physical_quantity)->minus($state->qty);
                $signedTotal = Money::zero();

                if (! $difference->isZero()) {
                    $incoming = $difference->isPositive();
                    $unitCost = $line->unit_cost !== null ? BigDecimal::of((string) $line->unit_cost) : $state->avgCost;

                    if ($incoming && $line->unit_cost === null && $state->avgCost->isZero()) {
                        throw InventoryException::make('cost_required', ['product' => $product->label()]);
                    }

                    $entry = new StockEntry(
                        productId: $product->id,
                        warehouseId: $warehouse->id,
                        branchId: $warehouse->branch_id,
                        date: $opname->date,
                        type: StockMovementType::Opname,
                        quantity: $difference->abs(),
                        source: $opname,
                        sourceLineId: $line->id,
                        totalCost: $incoming ? Money::of($difference->multipliedBy($unitCost)->toScale(Money::SCALE, RoundingMode::HalfUp)) : null,
                        inventoryAccountId: $this->accounts->inventory($product),
                        counterAccountId: $counter,
                    );

                    $movement = $incoming ? $this->inventory->receive($entry) : $this->inventory->issue($entry);
                    $journal->add($movement, $movement->total_cost);
                    $signedTotal = $incoming ? $movement->total_cost : $movement->total_cost->negated();
                }

                $line->update([
                    'system_quantity' => (string) $state->qty,
                    'difference' => (string) $difference,
                    'unit_cost' => $line->unit_cost ?? (string) $state->avgCost,
                    'total_cost' => $signedTotal->toDecimalString(),
                ]);
            }

            $record = $journal->record(
                date: $opname->date,
                branchId: $opname->branch_id,
                description: __('inventory.journal.opname', ['number' => $opname->number]),
                source: $opname,
                reference: $opname->number,
            );

            $opname->forceFill([
                'status' => StockDocumentStatus::Posted,
                'journal_id' => $record?->id,
                'posted_at' => now(),
                'posted_by' => $actor->id,
            ])->save();

            return $opname->refresh();
        });
    }
}

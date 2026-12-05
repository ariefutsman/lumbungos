<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use App\Domain\Accounting\Enums\DocumentType;
use App\Domain\Accounting\Services\DocumentNumberService;
use App\Domain\Inventory\DTOs\StockEntry;
use App\Domain\Inventory\Enums\StockDocumentStatus;
use App\Domain\Inventory\Enums\StockMovementType;
use App\Domain\Inventory\Exceptions\InventoryException;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Inventory\Models\StockTransferLine;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Inventory\Services\StockAccounts;
use App\Domain\Inventory\Services\StockDocumentRules;
use App\Domain\Inventory\Services\StockJournalBuilder;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Posting transfer stok (PRD 7.6): keluar dari gudang asal dengan biaya rata-rata, masuk ke gudang tujuan
 * dengan nilai yang sama persis, sehingga total nilai persediaan tidak berubah.
 *
 * Gudang beda cabang: (D) Persediaan cabang tujuan, (K) Persediaan cabang asal (D-047). Satu cabang: tanpa jurnal.
 */
final class PostStockTransferAction
{
    public function __construct(
        private readonly StockDocumentRules $rules,
        private readonly InventoryService $inventory,
        private readonly StockAccounts $accounts,
        private readonly DocumentNumberService $numbers,
    ) {}

    public function execute(User $actor, StockTransfer $transfer): StockTransfer
    {
        return DB::transaction(function () use ($actor, $transfer): StockTransfer {
            $transfer = $this->rules->lockDraft($transfer);
            $from = $this->rules->warehouse($actor, $transfer->warehouse_id);
            $to = $this->rules->warehouse($actor, $transfer->to_warehouse_id);
            $this->rules->ensureOpenPeriod($transfer->date);

            /** @var list<StockTransferLine> $lines */
            $lines = $transfer->lines()->get()->all();

            if ($lines === []) {
                throw InventoryException::make('lines_required');
            }

            $products = [];
            $pairs = [];

            foreach ($lines as $line) {
                $products[$line->id] = $this->rules->product($line->product_id);
                $pairs[] = [$line->product_id, $from->id];
                $pairs[] = [$line->product_id, $to->id];
            }

            $this->inventory->lockBalances($pairs);

            $transfer->number = $this->numbers->next(DocumentType::StockTransfer, $from->branch, $transfer->date);
            $transfer->save();

            $interBranch = $from->branch_id !== $to->branch_id;
            $journal = StockJournalBuilder::make();

            foreach ($lines as $line) {
                $product = $products[$line->id];
                $inventoryAccount = $this->accounts->inventory($product);
                $quantity = BigDecimal::of((string) $line->base_quantity);

                $out = $this->inventory->issue(new StockEntry(
                    productId: $product->id,
                    warehouseId: $from->id,
                    branchId: $from->branch_id,
                    date: $transfer->date,
                    type: StockMovementType::TransferOut,
                    quantity: $quantity,
                    source: $transfer,
                    sourceLineId: $line->id,
                    inventoryAccountId: $inventoryAccount,
                    counterAccountId: $interBranch ? $inventoryAccount : null,
                    counterBranchId: $interBranch ? $to->branch_id : null,
                ));

                $this->inventory->receive(new StockEntry(
                    productId: $product->id,
                    warehouseId: $to->id,
                    branchId: $to->branch_id,
                    date: $transfer->date,
                    type: StockMovementType::TransferIn,
                    quantity: $quantity,
                    source: $transfer,
                    sourceLineId: $line->id,
                    totalCost: $out->total_cost,
                    inventoryAccountId: $inventoryAccount,
                    pairedMovementId: $out->id,
                ));

                $line->update(['total_cost' => $out->total_cost]);
                $journal->add($out, $out->total_cost);
            }

            $record = $journal->record(
                date: $transfer->date,
                branchId: $transfer->branch_id,
                description: __('inventory.journal.transfer', ['number' => $transfer->number]),
                source: $transfer,
                reference: $transfer->number,
            );

            $transfer->forceFill([
                'status' => StockDocumentStatus::Posted,
                'journal_id' => $record?->id,
                'posted_at' => now(),
                'posted_by' => $actor->id,
            ])->save();

            return $transfer->refresh();
        });
    }
}

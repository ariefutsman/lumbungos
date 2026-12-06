<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Actions;

use App\Domain\Accounting\DTOs\JournalEntry;
use App\Domain\Accounting\Enums\DocumentType;
use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Services\DocumentNumberService;
use App\Domain\Accounting\Services\JournalService;
use App\Domain\Accounting\Support\JournalLines;
use App\Domain\Inventory\DTOs\StockEntry;
use App\Domain\Inventory\Enums\ProductType;
use App\Domain\Inventory\Enums\StockMovementType;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Inventory\Services\StockAccounts;
use App\Domain\Inventory\Services\StockDocumentRules;
use App\Domain\Inventory\Services\StockJournalBuilder;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\PurchaseReturnLine;
use App\Domain\Purchasing\Services\PayableService;
use App\Domain\Purchasing\Services\PurchaseAccounts;
use App\Domain\Purchasing\Services\PurchaseDocumentRules;
use App\Domain\Purchasing\Services\PurchaseReturnCalculator;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Tax\Enums\TaxType;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Posting retur pembelian (PRD 7.3, D-075).
 *
 * (D) Utang Usaha faktur asal = sampai sisa utangnya; (D) Uang Muka Pembelian = kelebihannya;
 * (K) PPN Masukan = PPN (bila tidak dikapitalisasi);
 * Barang stok keluar dengan biaya rata-rata saat ini: (K) Persediaan; selisih terhadap nilai beli → Selisih Persediaan.
 * Barang non-stok: (K) akun beban baris asal = nilai beli.
 */
final class PostPurchaseReturnAction
{
    public function __construct(
        private readonly PurchaseDocumentRules $rules,
        private readonly StockDocumentRules $stockRules,
        private readonly PurchaseReturnCalculator $calculator,
        private readonly InventoryService $inventory,
        private readonly StockAccounts $stockAccounts,
        private readonly PurchaseAccounts $accounts,
        private readonly DocumentNumberService $numbers,
        private readonly JournalService $journals,
        private readonly PayableService $payables,
    ) {}

    public function execute(User $actor, PurchaseReturn $return): PurchaseReturn
    {
        return DB::transaction(function () use ($actor, $return): PurchaseReturn {
            $return = $this->rules->lockDraft($return);
            $this->rules->ensureBranch($actor, $return->branch_id);
            $this->rules->ensureOpenPeriod($return->date);

            /** @var PurchaseInvoice $invoice */
            $invoice = PurchaseInvoice::query()->lockForUpdate()->findOrFail($return->purchase_invoice_id);
            $this->payables->refresh($invoice);

            // Nilai dihitung ulang terhadap qty yang masih bisa diretur saat ini.
            $calculation = $this->calculator->calculate($invoice, $return->lines()->get()->map(fn (PurchaseReturnLine $line): array => [
                'purchase_invoice_line_id' => $line->purchase_invoice_line_id,
                'quantity' => (string) $line->quantity,
                'notes' => $line->notes,
            ])->all());

            $return->fill($calculation['totals']);
            $return->lines()->delete();
            $return->lines()->createMany($calculation['lines']);

            $toInvoice = $return->total->isGreaterThan($invoice->amount_due) ? $invoice->amount_due : $return->total;
            $toDeposit = $return->total->minus($toInvoice);

            $return->forceFill([
                'number' => $this->numbers->next(DocumentType::PurchaseReturn, $return->branch, $return->date),
                'debited_to_invoice' => $toInvoice,
                'debited_to_deposit' => $toDeposit,
                'deposit_remaining' => $toDeposit,
            ])->save();

            $supplier = $invoice->supplier;
            $lines = (new JournalLines)
                ->debit($this->accounts->payable(), $toInvoice, $invoice->branch_id, $supplier)
                ->debit($this->accounts->supplierDeposit(), $toDeposit, partner: $supplier);

            if (! $invoice->vat_capitalized) {
                $lines->credit($this->accounts->vatIn($invoice->vatRate), $return->vat);
            }

            $this->bookLines($actor, $invoice, $return, $lines);

            $journal = $this->journals->record(new JournalEntry(
                date: $return->date,
                branchId: $return->branch_id,
                description: __('purchasing.journal.return', ['number' => $return->number, 'invoice' => $invoice->number, 'supplier' => $supplier->name]),
                origin: JournalOrigin::Document,
                lines: $lines->toArray(),
                reference: $return->number,
                source: $return,
            ));

            $return->forceFill([
                'status' => SalesDocumentStatus::Posted,
                'journal_id' => $journal->id,
                'posted_at' => now(),
                'posted_by' => $actor->id,
            ])->save();

            foreach ($return->lines()->with('invoiceLine')->get() as $line) {
                $line->invoiceLine->update(['returned_quantity' => (string) BigDecimal::of((string) $line->invoiceLine->returned_quantity)->plus((string) $line->base_quantity)]);
            }

            if ($invoice->vat_rate_id !== null && $return->vat->isPositive()) {
                $return->taxes()->create([
                    'tax_rate_id' => $invoice->vat_rate_id,
                    'type' => TaxType::Vat,
                    'base' => $return->dpp,
                    'amount' => $return->vat,
                ]);
            }

            $this->payables->refresh($invoice);

            return $return->refresh();
        });
    }

    /**
     * Stok keluar dengan biaya rata-rata: (D) Selisih Persediaan, (K) Persediaan; lalu (K) Selisih Persediaan = nilai beli,
     * sehingga sisanya = selisih nilai beli dan biaya rata-rata. Non-stok: (K) akun beban baris asal.
     */
    private function bookLines(User $actor, PurchaseInvoice $invoice, PurchaseReturn $return, JournalLines $lines): void
    {
        $returnLines = $return->lines()->with(['product.category', 'invoiceLine'])->get();
        $stockLines = $returnLines->filter(fn (PurchaseReturnLine $line): bool => $line->product->type === ProductType::Stock)->values();
        $builder = StockJournalBuilder::make();
        $adjustment = $this->accounts->inventoryAdjustment();

        if ($stockLines->isNotEmpty()) {
            $warehouse = $this->stockRules->warehouse($actor, $return->warehouse_id);
            $this->inventory->lockBalances($stockLines->map(fn (PurchaseReturnLine $line): array => [$line->product_id, $warehouse->id])->all());
        }

        foreach ($returnLines as $line) {
            $value = $this->calculator->purchaseValue($invoice, $line->dpp, $line->vat);

            if ($line->product->type !== ProductType::Stock) {
                $lines->credit($line->invoiceLine->debit_account_id ?? $this->accounts->expense($line->product), $value, $return->branch_id);

                continue;
            }

            $movement = $this->inventory->issue(new StockEntry(
                productId: $line->product_id,
                warehouseId: (int) $return->warehouse_id,
                branchId: $return->branch_id,
                date: $return->date,
                type: StockMovementType::PurchaseReturn,
                quantity: BigDecimal::of((string) $line->base_quantity),
                source: $return,
                sourceLineId: $line->id,
                inventoryAccountId: $this->stockAccounts->inventory($line->product),
                counterAccountId: $adjustment,
            ));

            $builder->add($movement, $movement->total_cost);
            $lines->credit($adjustment, $value, $return->branch_id);
            $line->update(['cost_amount' => $movement->total_cost]);
        }

        $lines->merge($builder->entries());
    }
}

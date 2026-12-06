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
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Inventory\Services\StockDocumentRules;
use App\Domain\Purchasing\Enums\PurchaseInvoiceKind;
use App\Domain\Purchasing\Exceptions\PurchasingException;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseInvoiceLine;
use App\Domain\Purchasing\Services\PayableService;
use App\Domain\Purchasing\Services\PurchaseAccounts;
use App\Domain\Purchasing\Services\PurchaseDocumentRules;
use App\Domain\Purchasing\Services\PurchaseInvoiceCalculator;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Tax\Enums\TaxType;
use App\Models\User;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Posting faktur pembelian (PRD 7.3, D-070).
 *
 * Kredit: (D) Persediaan (barang stok) / Beban (non-stok & jasa) = DPP + biaya tambahan (+ PPN bila dikapitalisasi);
 *         (D) PPN Masukan = PPN (perusahaan PKP); (K) Utang PPh = PPh dipotong; (K) Utang Usaha = total − PPh.
 * Saldo awal utang: (D) Saldo Awal Ekuitas, (K) Utang Usaha (D-076).
 * Barang stok masuk ke gudang dengan nilai `cost_amount` sehingga biaya rata-rata diperbarui (stok dikunci).
 */
final class PostPurchaseInvoiceAction
{
    public function __construct(
        private readonly PurchaseDocumentRules $rules,
        private readonly StockDocumentRules $stockRules,
        private readonly PurchaseInvoiceCalculator $calculator,
        private readonly InventoryService $inventory,
        private readonly PurchaseAccounts $accounts,
        private readonly DocumentNumberService $numbers,
        private readonly JournalService $journals,
        private readonly PayableService $payables,
    ) {}

    public function execute(User $actor, PurchaseInvoice $invoice): PurchaseInvoice
    {
        return DB::transaction(function () use ($actor, $invoice): PurchaseInvoice {
            $invoice = $this->rules->lockDraft($invoice);
            $this->rules->ensureBranch($actor, $invoice->branch_id);
            $this->rules->ensureOpenPeriod($invoice->date);
            $supplier = $this->rules->supplier($invoice->supplier_id);

            if ($invoice->kind !== PurchaseInvoiceKind::Opening) {
                $this->recalculate($invoice);
            }

            $invoice->number = $this->numbers->next(DocumentType::PurchaseInvoice, $invoice->branch, $invoice->date);
            $invoice->save();

            $lines = (new JournalLines)->credit($this->accounts->payable(), $invoice->payable, $invoice->branch_id, $supplier);

            if ($invoice->kind === PurchaseInvoiceKind::Opening) {
                $lines->debit($this->accounts->openingEquity(), $invoice->payable);
            } else {
                $this->bookPurchase($actor, $invoice, $lines);
            }

            $journal = $this->journals->record(new JournalEntry(
                date: $invoice->date,
                branchId: $invoice->branch_id,
                description: __('purchasing.journal.invoice_'.$invoice->kind->value, ['number' => $invoice->number, 'supplier' => $supplier->name, 'reference' => $invoice->reference ?? '-']),
                origin: JournalOrigin::Document,
                lines: $lines->toArray(),
                reference: $invoice->number,
                source: $invoice,
            ));

            $invoice->forceFill([
                'status' => SalesDocumentStatus::Posted,
                'journal_id' => $journal->id,
                'posted_at' => now(),
                'posted_by' => $actor->id,
            ])->save();

            $this->storeTaxes($invoice);
            $this->payables->refresh($invoice);

            return $invoice->refresh();
        });
    }

    /**
     * Pajak dihitung ulang dengan tarif yang berlaku pada tanggal faktur dan status PKP saat ini.
     */
    private function recalculate(PurchaseInvoice $invoice): void
    {
        $lines = $invoice->lines()->get();
        $calculation = $this->calculator->calculate([
            'prices_include_vat' => $invoice->prices_include_vat,
            'vat_rate_id' => $invoice->vat_rate_id,
            'withholding_rate_id' => $invoice->withholding_rate_id,
            'document_discount' => $invoice->document_discount->toDecimalString(),
            'additional_cost' => $invoice->additional_cost->toDecimalString(),
            'lines' => $lines->map(fn (PurchaseInvoiceLine $line): array => [
                'product_id' => $line->product_id,
                'unit_id' => $line->unit_id,
                'quantity' => (string) $line->quantity,
                'unit_price' => $line->unit_price->toDecimalString(),
                'discount_percent' => $line->discount_percent === null ? null : (string) $line->discount_percent,
                'discount' => $line->discount->toDecimalString(),
                'notes' => $line->notes,
            ])->all(),
        ], $invoice->supplier, $invoice->date);

        $invoice->fill([...$calculation->totals, 'vat_capitalized' => $calculation->vatCapitalized]);

        foreach ($lines->values() as $index => $line) {
            $line->fill($calculation->lines[$index])->save();
        }

        if ($invoice->payable->isNegative()) {
            throw PurchasingException::make('amount_invalid');
        }
    }

    private function bookPurchase(User $actor, PurchaseInvoice $invoice, JournalLines $lines): void
    {
        if (! $invoice->vat_capitalized) {
            $lines->debit($this->accounts->vatIn($invoice->vatRate), $invoice->vat);
        }

        $lines->credit($this->accounts->withholdingPayable($invoice->withholdingRate), $invoice->withholding, partner: $invoice->supplier);

        /** @var list<PurchaseInvoiceLine> $invoiceLines */
        $invoiceLines = $invoice->lines()->with('product.category')->get()->all();
        $stockLines = array_values(array_filter($invoiceLines, fn (PurchaseInvoiceLine $line): bool => $line->product->type === ProductType::Stock));

        if ($stockLines !== []) {
            $warehouse = $this->stockRules->warehouse($actor, $invoice->warehouse_id);
            $this->inventory->lockBalances(array_map(fn (PurchaseInvoiceLine $line): array => [$line->product_id, $warehouse->id], $stockLines));
        }

        foreach ($invoiceLines as $line) {
            $account = $this->accounts->debit($line->product);
            $lines->debit($account, $line->cost_amount, $invoice->branch_id);

            if ($line->product->type === ProductType::Stock) {
                $this->inventory->receive(new StockEntry(
                    productId: $line->product_id,
                    warehouseId: (int) $invoice->warehouse_id,
                    branchId: $invoice->branch_id,
                    date: $invoice->date,
                    type: StockMovementType::Purchase,
                    quantity: BigDecimal::of((string) $line->base_quantity),
                    source: $invoice,
                    sourceLineId: $line->id,
                    totalCost: $line->cost_amount,
                    inventoryAccountId: $account,
                    counterAccountId: $this->accounts->payable(),
                ));
            }

            $line->update(['debit_account_id' => $account]);
            $this->updateLastPurchasePrice($invoice, $line);
        }
    }

    /**
     * Harga beli terakhir = harga per satuan dasar setelah diskon, sebelum PPN (D-074).
     * Faktur bertanggal mundur tidak menimpa harga dari faktur yang lebih baru.
     */
    private function updateLastPurchasePrice(PurchaseInvoice $invoice, PurchaseInvoiceLine $line): void
    {
        $newer = PurchaseInvoiceLine::query()
            ->where('product_id', $line->product_id)
            ->whereHas('invoice', fn ($query) => $query
                ->where('status', SalesDocumentStatus::Posted->value)
                ->where('date', '>', $invoice->date->toDateString()))
            ->exists();

        if ($newer) {
            return;
        }

        $price = Money::of($line->dpp->getAmount()->dividedBy((string) $line->base_quantity, Money::SCALE, RoundingMode::HalfUp));
        Product::query()->whereKey($line->product_id)->update(['last_purchase_price' => $price->toDecimalString()]);
    }

    private function storeTaxes(PurchaseInvoice $invoice): void
    {
        $invoice->taxes()->delete();

        if ($invoice->vat_rate_id !== null && $invoice->vat->isPositive()) {
            $invoice->taxes()->create(['tax_rate_id' => $invoice->vat_rate_id, 'type' => TaxType::Vat, 'base' => $invoice->vat_base, 'amount' => $invoice->vat]);
        }

        if ($invoice->withholding_rate_id !== null && $invoice->withholding->isPositive()) {
            $invoice->taxes()->create(['tax_rate_id' => $invoice->withholding_rate_id, 'type' => $invoice->withholdingRate->type, 'base' => $invoice->withholding_base, 'amount' => $invoice->withholding]);
        }
    }
}

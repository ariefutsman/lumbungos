<?php

declare(strict_types=1);

namespace App\Domain\Sales\Actions;

use App\Domain\Accounting\DTOs\JournalEntry;
use App\Domain\Accounting\Enums\DocumentType;
use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Models\Journal;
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
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Enums\SalesInvoiceKind;
use App\Domain\Sales\Exceptions\SalesException;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesInvoiceLine;
use App\Domain\Sales\Services\CreditLimitService;
use App\Domain\Sales\Services\ReceivableService;
use App\Domain\Sales\Services\SalesAccounts;
use App\Domain\Sales\Services\SalesDocumentRules;
use App\Domain\Sales\Services\SalesInvoiceCalculator;
use App\Domain\Tax\Enums\TaxType;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Posting faktur penjualan (PRD 7.2).
 *
 * Kredit:  (D) Piutang = total; (K) Penjualan = DPP per akun pendapatan; (K) PPN Keluaran = PPN.
 * Tunai:   piutang diganti (D) Kas/Bank = total − PPh dipotong, dan (D) Pajak Dibayar di Muka = PPh (D-056, D-057).
 * Saldo awal piutang: (D) Piutang, (K) Saldo Awal Ekuitas (D-062).
 * Barang stok: (D) HPP, (K) Persediaan = qty × biaya rata-rata gudang (InventoryService, stok dikunci).
 * Diskon dicatat neto: pendapatan = DPP setelah diskon (D-055).
 */
final class PostSalesInvoiceAction
{
    public function __construct(
        private readonly SalesDocumentRules $rules,
        private readonly StockDocumentRules $stockRules,
        private readonly SalesInvoiceCalculator $calculator,
        private readonly InventoryService $inventory,
        private readonly StockAccounts $stockAccounts,
        private readonly SalesAccounts $accounts,
        private readonly DocumentNumberService $numbers,
        private readonly JournalService $journals,
        private readonly CreditLimitService $creditLimit,
        private readonly ReceivableService $receivables,
    ) {}

    public function execute(User $actor, SalesInvoice $invoice): SalesInvoice
    {
        return DB::transaction(function () use ($actor, $invoice): SalesInvoice {
            $invoice = $this->rules->lockDraft($invoice);
            $this->rules->ensureBranch($actor, $invoice->branch_id);
            $this->rules->ensureOpenPeriod($invoice->date);
            $customer = $this->rules->customer($invoice->customer_id);

            if ($invoice->kind !== SalesInvoiceKind::Opening) {
                $this->recalculate($actor, $invoice);
            }

            $this->creditLimit->enforce($invoice);

            $invoice->number = $this->numbers->next(DocumentType::SalesInvoice, $invoice->branch, $invoice->date);
            $invoice->save();

            $lines = new JournalLines;

            if ($invoice->kind === SalesInvoiceKind::Opening) {
                $lines->debit($this->accounts->receivable($customer), $invoice->total, partner: $customer)
                    ->credit($this->accounts->openingEquity(), $invoice->total);
            } else {
                $this->bookSale($actor, $invoice, $lines);
            }

            $journal = $this->record($invoice, $lines);

            $invoice->forceFill([
                'status' => SalesDocumentStatus::Posted,
                'journal_id' => $journal?->id,
                'posted_at' => now(),
                'posted_by' => $actor->id,
            ])->save();

            $this->storeTaxes($invoice);
            $this->receivables->refresh($invoice);

            return $invoice->refresh();
        });
    }

    /**
     * Pajak dihitung ulang dengan tarif yang berlaku pada tanggal faktur.
     */
    private function recalculate(User $actor, SalesInvoice $invoice): void
    {
        $lines = $invoice->lines()->get();
        $calculation = $this->calculator->calculate([
            'prices_include_vat' => $invoice->prices_include_vat,
            'vat_rate_id' => $invoice->vat_rate_id,
            'withholding_rate_id' => $invoice->withholding_rate_id,
            'document_discount' => $invoice->document_discount->toDecimalString(),
            'lines' => $lines->map(fn (SalesInvoiceLine $line): array => [
                'product_id' => $line->product_id,
                'unit_id' => $line->unit_id,
                'quantity' => (string) $line->quantity,
                'unit_price' => $line->unit_price->toDecimalString(),
                'discount_percent' => $line->discount_percent === null ? null : (string) $line->discount_percent,
                'discount' => $line->discount->toDecimalString(),
                'notes' => $line->notes,
            ])->all(),
        ], $invoice->date);

        $invoice->fill($calculation->totals());

        foreach ($lines->values() as $index => $line) {
            $line->fill($calculation->lines[$index])->save();
        }

        if ($invoice->kind === SalesInvoiceKind::Cash) {
            $this->rules->cashAccount($actor, $invoice->cash_bank_account_id, $invoice->branch_id);
        }
    }

    private function bookSale(User $actor, SalesInvoice $invoice, JournalLines $lines): void
    {
        $customer = $invoice->customer;
        $lines->credit($this->accounts->vatOut($invoice->vatRate), $invoice->vat);

        if ($invoice->kind === SalesInvoiceKind::Cash) {
            $cashAccountId = $invoice->cashBankAccount->account_id;
            $lines->debit($cashAccountId, $invoice->total->minus($invoice->withholding))
                ->debit($this->accounts->prepaidWithholding($invoice->withholdingRate), $invoice->withholding);
        } else {
            $lines->debit($this->accounts->receivable($customer), $invoice->total, partner: $customer);
        }

        /** @var list<SalesInvoiceLine> $invoiceLines */
        $invoiceLines = $invoice->lines()->with('product.category')->get()->all();
        $stockLines = array_values(array_filter($invoiceLines, fn (SalesInvoiceLine $line): bool => $line->product->type === ProductType::Stock));

        if ($stockLines !== []) {
            $warehouse = $this->stockRules->warehouse($actor, $invoice->warehouse_id);
            $this->inventory->lockBalances(array_map(fn (SalesInvoiceLine $line): array => [$line->product_id, $warehouse->id], $stockLines));
        }

        $stock = StockJournalBuilder::make();

        foreach ($invoiceLines as $line) {
            $revenueAccount = $this->accounts->revenue($line->product);
            $lines->credit($revenueAccount, $line->dpp);
            $attributes = ['revenue_account_id' => $revenueAccount];

            if ($line->product->type === ProductType::Stock) {
                $movement = $this->inventory->issue(new StockEntry(
                    productId: $line->product_id,
                    warehouseId: (int) $invoice->warehouse_id,
                    branchId: $invoice->branch_id,
                    date: $invoice->date,
                    type: StockMovementType::Sale,
                    quantity: BigDecimal::of((string) $line->base_quantity),
                    source: $invoice,
                    sourceLineId: $line->id,
                    inventoryAccountId: $this->stockAccounts->inventory($line->product),
                    counterAccountId: $this->accounts->cogs($line->product),
                ));

                $stock->add($movement, $movement->total_cost);
                $attributes['cogs_amount'] = $movement->total_cost;
            }

            $line->update($attributes);
        }

        $lines->merge($stock->entries());
    }

    private function record(SalesInvoice $invoice, JournalLines $lines): ?Journal
    {
        $entries = $lines->toArray();

        if ($entries === []) {
            return null;
        }

        return $this->journals->record(new JournalEntry(
            date: $invoice->date,
            branchId: $invoice->branch_id,
            description: __('sales.journal.invoice_'.$invoice->kind->value, ['number' => $invoice->number, 'customer' => $invoice->customer->name]),
            origin: JournalOrigin::Document,
            lines: $entries,
            reference: $invoice->number,
            source: $invoice,
        ));
    }

    private function storeTaxes(SalesInvoice $invoice): void
    {
        $invoice->taxes()->delete();

        if ($invoice->vat_rate_id !== null && $invoice->vat_base->isPositive()) {
            $invoice->taxes()->create(['tax_rate_id' => $invoice->vat_rate_id, 'type' => TaxType::Vat, 'base' => $invoice->vat_base, 'amount' => $invoice->vat]);
        }

        if ($invoice->withholding_rate_id !== null && $invoice->withholding->isPositive()) {
            $invoice->taxes()->create(['tax_rate_id' => $invoice->withholding_rate_id, 'type' => $invoice->withholdingRate->type, 'base' => $invoice->withholding_base, 'amount' => $invoice->withholding]);
        }

        if ($invoice->total->isNegative()) {
            throw SalesException::make('amount_invalid');
        }
    }
}

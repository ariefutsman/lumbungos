<?php

declare(strict_types=1);

namespace App\Domain\Sales\Actions;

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
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Sales\Models\SalesReturnLine;
use App\Domain\Sales\Services\ReceivableService;
use App\Domain\Sales\Services\SalesAccounts;
use App\Domain\Sales\Services\SalesDocumentRules;
use App\Domain\Sales\Services\SalesReturnCalculator;
use App\Domain\Tax\Enums\TaxType;
use App\Models\User;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Posting retur penjualan (PRD 7.2, D-061).
 *
 * (D) Retur Penjualan = DPP; (D) PPN Keluaran = PPN;
 * (K) Piutang faktur asal = sampai sisa piutangnya; (K) Uang Muka Pelanggan = kelebihannya.
 * Barang stok masuk kembali dengan HPP faktur asal: (D) Persediaan, (K) HPP.
 */
final class PostSalesReturnAction
{
    public function __construct(
        private readonly SalesDocumentRules $rules,
        private readonly StockDocumentRules $stockRules,
        private readonly SalesReturnCalculator $calculator,
        private readonly InventoryService $inventory,
        private readonly StockAccounts $stockAccounts,
        private readonly SalesAccounts $accounts,
        private readonly DocumentNumberService $numbers,
        private readonly JournalService $journals,
        private readonly ReceivableService $receivables,
    ) {}

    public function execute(User $actor, SalesReturn $return): SalesReturn
    {
        return DB::transaction(function () use ($actor, $return): SalesReturn {
            $return = $this->rules->lockDraft($return);
            $this->rules->ensureBranch($actor, $return->branch_id);
            $this->rules->ensureOpenPeriod($return->date);

            /** @var SalesInvoice $invoice */
            $invoice = SalesInvoice::query()->lockForUpdate()->findOrFail($return->sales_invoice_id);
            $this->receivables->refresh($invoice);

            // Nilai dihitung ulang terhadap qty yang masih bisa diretur saat ini.
            $calculation = $this->calculator->calculate($invoice, $return->lines()->get()->map(fn (SalesReturnLine $line): array => [
                'sales_invoice_line_id' => $line->sales_invoice_line_id,
                'quantity' => (string) $line->quantity,
                'notes' => $line->notes,
            ])->all());

            $return->fill($calculation['totals']);
            $return->lines()->delete();
            $return->lines()->createMany($calculation['lines']);

            $toInvoice = $return->total->isGreaterThan($invoice->amount_due) ? $invoice->amount_due : $return->total;
            $toDeposit = $return->total->minus($toInvoice);

            $return->forceFill([
                'number' => $this->numbers->next(DocumentType::SalesReturn, $return->branch, $return->date),
                'credited_to_invoice' => $toInvoice,
                'credited_to_deposit' => $toDeposit,
                'deposit_remaining' => $toDeposit,
            ])->save();

            $customer = $invoice->customer;
            $lines = (new JournalLines)
                ->debit($this->accounts->salesReturn(), $return->dpp)
                ->debit($this->accounts->vatOut($invoice->vatRate), $return->vat)
                ->credit($this->accounts->receivable($customer), $toInvoice, $invoice->branch_id, $customer)
                ->credit($this->accounts->customerDeposit(), $toDeposit, partner: $customer);

            $lines->merge($this->restock($actor, $return)->entries());

            $journal = $this->journals->record(new JournalEntry(
                date: $return->date,
                branchId: $return->branch_id,
                description: __('sales.journal.return', ['number' => $return->number, 'invoice' => $invoice->number, 'customer' => $customer->name]),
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

            $this->receivables->refresh($invoice);

            return $return->refresh();
        });
    }

    private function restock(User $actor, SalesReturn $return): StockJournalBuilder
    {
        $builder = StockJournalBuilder::make();
        $lines = $return->lines()->with('product.category')->get()
            ->filter(fn (SalesReturnLine $line): bool => $line->product->type === ProductType::Stock)
            ->values();

        if ($lines->isEmpty()) {
            return $builder;
        }

        $warehouse = $this->stockRules->warehouse($actor, $return->warehouse_id);
        $this->inventory->lockBalances($lines->map(fn (SalesReturnLine $line): array => [$line->product_id, $warehouse->id])->all());

        foreach ($lines as $line) {
            $movement = $this->inventory->receive(new StockEntry(
                productId: $line->product_id,
                warehouseId: $warehouse->id,
                branchId: $warehouse->branch_id,
                date: $return->date,
                type: StockMovementType::SalesReturn,
                quantity: BigDecimal::of((string) $line->base_quantity),
                source: $return,
                sourceLineId: $line->id,
                totalCost: $line->cogs_amount ?? Money::zero(),
                inventoryAccountId: $this->stockAccounts->inventory($line->product),
                counterAccountId: $this->accounts->cogs($line->product),
            ));

            $builder->add($movement, $movement->total_cost);
        }

        return $builder;
    }
}

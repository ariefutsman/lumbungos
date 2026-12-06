<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Actions;

use App\Domain\Inventory\Services\StockDocumentRules;
use App\Domain\Purchasing\Enums\PurchaseInvoiceKind;
use App\Domain\Purchasing\Exceptions\PurchasingException;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Services\PurchaseDocumentRules;
use App\Domain\Purchasing\Services\PurchaseInvoiceCalculator;
use App\Domain\Shared\Support\NumberInput;
use App\Models\User;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;

/**
 * Simpan draft faktur pembelian (PRD 7.3).
 *
 * - Kredit: gudang menentukan cabang; baris & pajak dihitung ulang setiap kali disimpan.
 * - Saldo awal utang: cabang + nilai sisa utang, tanpa baris & pajak (D-076).
 * - Jatuh tempo = tanggal + termin (bawaan termin supplier) bila tidak diisi.
 */
final class SavePurchaseInvoiceAction
{
    public function __construct(
        private readonly PurchaseDocumentRules $rules,
        private readonly StockDocumentRules $stockRules,
        private readonly PurchaseInvoiceCalculator $calculator,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, array $data, ?PurchaseInvoice $invoice = null): PurchaseInvoice
    {
        return DB::transaction(function () use ($actor, $data, $invoice): PurchaseInvoice {
            if ($invoice !== null) {
                $invoice = $this->rules->lockDraft($invoice);
                $this->rules->ensureBranch($actor, $invoice->branch_id);
            }

            $kind = $invoice?->kind ?? PurchaseInvoiceKind::tryFrom((string) ($data['kind'] ?? '')) ?? throw PurchasingException::make('kind_invalid');
            $date = $this->rules->date($data['date'] ?? null);
            $supplier = $this->rules->supplier($data['supplier_id'] ?? null);
            $term = blank($data['payment_term_days'] ?? null) ? $supplier->payment_term_days : NumberInput::days($data['payment_term_days']);
            $dueDate = blank($data['due_date'] ?? null) ? $date->addDays($term) : $this->rules->date($data['due_date'], 'due_date_invalid');

            if ($dueDate->lessThan($date)) {
                throw PurchasingException::make('due_date_invalid');
            }

            $attributes = [
                'kind' => $kind,
                'date' => $date,
                'due_date' => $dueDate,
                'supplier_id' => $supplier->id,
                'payment_term_days' => $term,
                'reference' => filled($data['reference'] ?? null) ? (string) $data['reference'] : null,
                'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
                'warehouse_id' => null,
                'prices_include_vat' => false,
                'vat_rate_id' => null,
                'withholding_rate_id' => null,
                'tax_invoice_number' => null,
                'tax_invoice_date' => null,
                'vat_capitalized' => false,
            ];
            $lines = [];

            if ($kind === PurchaseInvoiceKind::Opening) {
                $branch = $this->rules->branch($actor, $data['branch_id'] ?? null);
                $amount = $this->rules->money($data['opening_amount'] ?? null);

                if (! $amount->isPositive()) {
                    throw PurchasingException::make('amount_invalid');
                }

                $attributes += ['branch_id' => $branch->id];
                $attributes = array_merge($attributes, array_fill_keys(PurchaseInvoice::MONEY, Money::zero()), [
                    'subtotal' => $amount,
                    'dpp' => $amount,
                    'total' => $amount,
                    'payable' => $amount,
                ]);
            } else {
                $warehouse = $this->stockRules->warehouse($actor, $data['warehouse_id'] ?? null);
                $calculation = $this->calculator->calculate($data, $supplier, $date);

                $attributes = array_merge($attributes, $calculation->totals, [
                    'branch_id' => $warehouse->branch_id,
                    'warehouse_id' => $warehouse->id,
                    'prices_include_vat' => (bool) ($data['prices_include_vat'] ?? false),
                    'vat_rate_id' => $calculation->vatRate?->id,
                    'withholding_rate_id' => $calculation->withholdingRate?->id,
                    'vat_capitalized' => $calculation->vatCapitalized,
                    'tax_invoice_number' => filled($data['tax_invoice_number'] ?? null) ? (string) $data['tax_invoice_number'] : null,
                    'tax_invoice_date' => filled($data['tax_invoice_date'] ?? null) ? $this->rules->date($data['tax_invoice_date']) : null,
                ]);

                $lines = $calculation->lines;
            }

            $invoice ??= new PurchaseInvoice;
            $invoice->forceFill(['kind' => $kind])->fill($attributes);
            $invoice->amount_due = $invoice->payable;
            $invoice->save();

            $invoice->lines()->delete();
            $invoice->lines()->createMany($lines);

            return $invoice->refresh();
        });
    }
}

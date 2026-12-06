<?php

declare(strict_types=1);

namespace App\Domain\Sales\Actions;

use App\Domain\Inventory\Services\StockDocumentRules;
use App\Domain\Sales\Enums\SalesInvoiceKind;
use App\Domain\Sales\Exceptions\SalesException;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Services\SalesDocumentRules;
use App\Domain\Sales\Services\SalesInvoiceCalculator;
use App\Domain\Shared\Support\NumberInput;
use App\Models\User;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;

/**
 * Simpan draft faktur penjualan (PRD 7.2).
 *
 * - Kredit/tunai: gudang menentukan cabang; baris dihitung ulang (pajak per dokumen) setiap kali disimpan.
 * - Tunai: wajib rekening kas/bank cabang sendiri atau bersama (D-057).
 * - Saldo awal piutang: cabang + nilai sisa piutang, tanpa baris & pajak (D-062).
 * - Jatuh tempo = tanggal + termin (bawaan termin pelanggan) bila tidak diisi.
 */
final class SaveSalesInvoiceAction
{
    public function __construct(
        private readonly SalesDocumentRules $rules,
        private readonly StockDocumentRules $stockRules,
        private readonly SalesInvoiceCalculator $calculator,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, array $data, ?SalesInvoice $invoice = null): SalesInvoice
    {
        return DB::transaction(function () use ($actor, $data, $invoice): SalesInvoice {
            if ($invoice !== null) {
                $invoice = $this->rules->lockDraft($invoice);
                $this->rules->ensureBranch($actor, $invoice->branch_id);
            }

            // Kredit ↔ tunai boleh diganti selama draft; saldo awal tetap saldo awal.
            $requested = SalesInvoiceKind::tryFrom((string) ($data['kind'] ?? ''));
            $kind = match (true) {
                $invoice === null => $requested ?? throw SalesException::make('kind_invalid'),
                $invoice->kind !== SalesInvoiceKind::Opening && in_array($requested, [SalesInvoiceKind::Credit, SalesInvoiceKind::Cash], true) => $requested,
                default => $invoice->kind,
            };

            $date = $this->rules->date($data['date'] ?? null);
            $customer = $this->rules->customer($data['customer_id'] ?? null);
            $term = blank($data['payment_term_days'] ?? null) ? $customer->payment_term_days : NumberInput::days($data['payment_term_days']);
            $dueDate = blank($data['due_date'] ?? null) ? $date->addDays($term) : $this->rules->date($data['due_date'], 'due_date_invalid');

            if ($kind === SalesInvoiceKind::Cash) {
                $dueDate = $date;
            }

            if ($dueDate->lessThan($date)) {
                throw SalesException::make('due_date_invalid');
            }

            $attributes = [
                'kind' => $kind,
                'date' => $date,
                'due_date' => $dueDate,
                'customer_id' => $customer->id,
                'payment_term_days' => $kind === SalesInvoiceKind::Cash ? 0 : $term,
                'reference' => filled($data['reference'] ?? null) ? (string) $data['reference'] : null,
                'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
                'cash_bank_account_id' => null,
                'warehouse_id' => null,
                'prices_include_vat' => false,
                'vat_rate_id' => null,
                'withholding_rate_id' => null,
                'tax_invoice_number' => null,
                'tax_invoice_date' => null,
            ];
            $lines = [];

            if ($kind === SalesInvoiceKind::Opening) {
                $branch = $this->rules->branch($actor, $data['branch_id'] ?? null);
                $amount = $this->rules->money($data['opening_amount'] ?? null);

                if (! $amount->isPositive()) {
                    throw SalesException::make('amount_invalid');
                }

                $attributes += ['branch_id' => $branch->id];
                $attributes = array_merge($attributes, array_fill_keys(SalesInvoice::MONEY, Money::zero()), ['subtotal' => $amount, 'dpp' => $amount, 'total' => $amount]);
            } else {
                $warehouse = $this->stockRules->warehouse($actor, $data['warehouse_id'] ?? null);
                $calculation = $this->calculator->calculate($data, $date);

                $attributes = array_merge($attributes, $calculation->totals(), [
                    'branch_id' => $warehouse->branch_id,
                    'warehouse_id' => $warehouse->id,
                    'prices_include_vat' => (bool) ($data['prices_include_vat'] ?? false),
                    'vat_rate_id' => $calculation->vatRate?->id,
                    'withholding_rate_id' => $calculation->withholdingRate?->id,
                    'tax_invoice_number' => filled($data['tax_invoice_number'] ?? null) ? (string) $data['tax_invoice_number'] : null,
                    'tax_invoice_date' => filled($data['tax_invoice_date'] ?? null) ? $this->rules->date($data['tax_invoice_date']) : null,
                ]);

                if ($kind === SalesInvoiceKind::Cash) {
                    $attributes['cash_bank_account_id'] = $this->rules->cashAccount($actor, $data['cash_bank_account_id'] ?? null, $warehouse->branch_id)->id;
                }

                $lines = $calculation->lines;
            }

            $invoice ??= new SalesInvoice;
            $invoice->forceFill(['kind' => $kind])->fill($attributes);
            $invoice->amount_due = $invoice->total;
            $invoice->save();

            $invoice->lines()->delete();
            $invoice->lines()->createMany($lines);

            return $invoice->refresh();
        });
    }
}

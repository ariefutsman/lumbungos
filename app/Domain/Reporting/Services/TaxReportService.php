<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\CashBank\Models\CashOut;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Sales\Enums\PaymentType;
use App\Domain\Sales\Enums\SalesInvoiceKind;
use App\Domain\Sales\Models\DocumentTax;
use App\Domain\Sales\Models\PaymentAllocation;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Tax\Enums\TaxType;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Data laporan pajak (PRD 9.4) dari `document_taxes` dokumen posted, menurut tanggal dokumen (D-104).
 *
 * - PPN Keluaran: faktur penjualan − retur penjualan.
 * - PPN Masukan: faktur pembelian & kas keluar yang PPN-nya tidak dikapitalisasi − retur pembelian.
 * - PPh dipotong pihak lain: faktur tunai (saat posting) dan alokasi penerimaan faktur kredit (nilai final, D-056).
 * - PPh yang kita potong: faktur pembelian dan kas keluar.
 */
final class TaxReportService
{
    /**
     * PPN per bulan (kunci YYYY-MM).
     *
     * @param  list<int>|null  $branchIds
     * @return array<string, array{output: Money, input: Money}>
     */
    public function vatByMonth(CarbonImmutable $from, CarbonImmutable $until, ?array $branchIds): array
    {
        $result = [];
        $add = function (Collection $rows, string $side, int $sign) use (&$result): void {
            foreach ($rows as $month => $amount) {
                $result[$month] ??= ['output' => Money::zero(), 'input' => Money::zero()];
                $value = Money::of((string) $amount);
                $result[$month][$side] = $sign > 0 ? $result[$month][$side]->plus($value) : $result[$month][$side]->minus($value);
            }
        };

        $monthly = fn (Builder $query): Collection => $query
            ->groupByRaw("to_char(d.date, 'YYYY-MM')")
            ->selectRaw("to_char(d.date, 'YYYY-MM') AS month, SUM(document_taxes.amount) AS amount")
            ->toBase()
            ->pluck('amount', 'month');

        $add($monthly($this->vat(SalesInvoice::class, 'sales_invoices', $from, $until, $branchIds)), 'output', 1);
        $add($monthly($this->vat(SalesReturn::class, 'sales_returns', $from, $until, $branchIds)), 'output', -1);
        $add($monthly($this->vat(PurchaseInvoice::class, 'purchase_invoices', $from, $until, $branchIds)->where('d.vat_capitalized', false)), 'input', 1);
        $add($monthly($this->vat(CashOut::class, 'cash_transactions', $from, $until, $branchIds)->where('d.vat_capitalized', false)), 'input', 1);
        $add($monthly($this->purchaseReturnVat($from, $until, $branchIds)), 'input', -1);

        ksort($result);

        return $result;
    }

    /**
     * Faktur pajak keluaran/masukan beserta nota retur (nilai negatif).
     *
     * @param  list<int>|null  $branchIds
     * @return array{output: list<array<string, mixed>>, input: list<array<string, mixed>>}
     */
    public function taxInvoices(CarbonImmutable $from, CarbonImmutable $until, ?array $branchIds): array
    {
        $columns = ['d.date', 'd.number', 'document_taxes.base', 'document_taxes.amount'];

        $sales = $this->vat(SalesInvoice::class, 'sales_invoices', $from, $until, $branchIds)
            ->join('customers as p', 'p.id', '=', 'd.customer_id')
            ->get([...$columns, 'd.tax_invoice_number', 'd.tax_invoice_date', 'p.name as party', 'p.npwp', DB::raw('NULL as reference')]);
        $salesReturns = $this->vat(SalesReturn::class, 'sales_returns', $from, $until, $branchIds)
            ->join('customers as p', 'p.id', '=', 'd.customer_id')
            ->join('sales_invoices as i', 'i.id', '=', 'd.sales_invoice_id')
            ->get([...$columns, 'i.tax_invoice_number', DB::raw('NULL as tax_invoice_date'), 'p.name as party', 'p.npwp', 'i.number as reference']);
        $purchases = $this->vat(PurchaseInvoice::class, 'purchase_invoices', $from, $until, $branchIds)
            ->where('d.vat_capitalized', false)
            ->join('suppliers as p', 'p.id', '=', 'd.supplier_id')
            ->get([...$columns, 'd.tax_invoice_number', 'd.tax_invoice_date', 'p.name as party', 'p.npwp', DB::raw('NULL as reference')]);
        $purchaseReturns = $this->purchaseReturnVat($from, $until, $branchIds)
            ->join('suppliers as p', 'p.id', '=', 'd.supplier_id')
            ->get([...$columns, 'i.tax_invoice_number', DB::raw('NULL as tax_invoice_date'), 'p.name as party', 'p.npwp', 'i.number as reference']);

        $map = fn (Collection $rows, bool $isReturn): array => $rows->map(fn ($row): array => [
            'date' => CarbonImmutable::parse($row->date),
            'number' => (string) $row->number,
            'reference' => $row->reference,
            'party' => (string) $row->party,
            'npwp' => $row->npwp,
            'tax_invoice_number' => $row->tax_invoice_number,
            'tax_invoice_date' => $row->tax_invoice_date !== null ? CarbonImmutable::parse($row->tax_invoice_date) : null,
            'is_return' => $isReturn,
            'base' => $isReturn ? Money::of((string) $row->getRawOriginal('base'))->negated() : Money::of((string) $row->getRawOriginal('base')),
            'amount' => $isReturn ? Money::of((string) $row->getRawOriginal('amount'))->negated() : Money::of((string) $row->getRawOriginal('amount')),
        ])->all();

        $sort = function (array $rows): array {
            usort($rows, fn (array $a, array $b): int => [$a['date'], $a['number']] <=> [$b['date'], $b['number']]);

            return $rows;
        };

        return [
            'output' => $sort([...$map($sales, false), ...$map($salesReturns, true)]),
            'input' => $sort([...$map($purchases, false), ...$map($purchaseReturns, true)]),
        ];
    }

    /**
     * Bukti potong PPh 23 / 4(2) (dan PPh 21 atas pembelian/kas keluar).
     *
     * @param  list<int>|null  $branchIds
     * @return array{withheld_by_others: list<array<string, mixed>>, withheld_by_us: list<array<string, mixed>>}
     */
    public function withholdings(CarbonImmutable $from, CarbonImmutable $until, ?array $branchIds): array
    {
        $types = [TaxType::Pph23->value, TaxType::Pph42->value];
        $payableTypes = [TaxType::Pph23->value, TaxType::Pph42->value, TaxType::Pph21->value];
        $row = fn ($item, string $party): array => [
            'date' => CarbonImmutable::parse($item->date),
            'number' => (string) $item->number,
            'reference' => $item->reference ?? null,
            'party' => $party,
            'npwp' => $item->npwp ?? null,
            'type' => TaxType::from((string) $item->tax_type),
            'base' => Money::of((string) $item->tax_base),
            'amount' => Money::of((string) $item->tax_amount),
        ];

        // Faktur tunai: PPh dipotong pelanggan dicatat saat posting.
        $cashSales = $this->taxes(SalesInvoice::class, 'sales_invoices', $from, $until, $branchIds, $types)
            ->where('d.kind', SalesInvoiceKind::Cash->value)
            ->join('customers as p', 'p.id', '=', 'd.customer_id')
            ->get(['d.date', 'd.number', 'p.name as party', 'p.npwp', 'document_taxes.type as tax_type', 'document_taxes.base as tax_base', 'document_taxes.amount as tax_amount']);

        // Faktur kredit: nilai final di alokasi penerimaan (D-056).
        $receipts = PaymentAllocation::query()
            ->join('payments as pay', 'pay.id', '=', 'payment_allocations.payment_id')
            ->join('sales_invoices as s', fn ($join) => $join->on('s.id', '=', 'payment_allocations.invoice_id')->where('payment_allocations.invoice_type', (new SalesInvoice)->getMorphClass()))
            ->join('tax_rates as r', 'r.id', '=', 's.withholding_rate_id')
            ->join('customers as p', 'p.id', '=', 's.customer_id')
            ->where('pay.type', PaymentType::Receive->value)
            ->where('pay.status', 'posted')
            ->where('payment_allocations.is_posted', true)
            ->where('payment_allocations.withholding', '>', 0)
            ->whereIn('r.type', $types)
            ->whereBetween('payment_allocations.date', [$from->toDateString(), $until->toDateString()])
            ->when($branchIds !== null, fn ($query) => $query->whereIn('pay.branch_id', $branchIds))
            ->get(['payment_allocations.date', 'pay.number', 's.number as reference', 'p.name as party', 'p.npwp', 'r.type as tax_type', 's.withholding_base as tax_base', 'payment_allocations.withholding as tax_amount']);

        $purchases = $this->taxes(PurchaseInvoice::class, 'purchase_invoices', $from, $until, $branchIds, $payableTypes)
            ->join('suppliers as p', 'p.id', '=', 'd.supplier_id')
            ->get(['d.date', 'd.number', 'p.name as party', 'p.npwp', 'document_taxes.type as tax_type', 'document_taxes.base as tax_base', 'document_taxes.amount as tax_amount']);

        $cashOut = $this->taxes(CashOut::class, 'cash_transactions', $from, $until, $branchIds, $payableTypes)
            ->leftJoin('suppliers as p', 'p.id', '=', 'd.supplier_id')
            ->get(['d.date', 'd.number', 'p.name as party', 'p.npwp', 'document_taxes.type as tax_type', 'document_taxes.base as tax_base', 'document_taxes.amount as tax_amount']);

        $sort = function (array $rows): array {
            usort($rows, fn (array $a, array $b): int => [$a['date'], $a['number']] <=> [$b['date'], $b['number']]);

            return $rows;
        };

        return [
            'withheld_by_others' => $sort([
                ...$cashSales->map(fn ($item): array => $row($item, (string) $item->party))->all(),
                ...$receipts->map(fn ($item): array => $row($item, (string) $item->party))->all(),
            ]),
            'withheld_by_us' => $sort([
                ...$purchases->map(fn ($item): array => $row($item, (string) $item->party))->all(),
                ...$cashOut->map(fn ($item): array => $row($item, (string) ($item->party ?? '')))->all(),
            ]),
        ];
    }

    /**
     * @param  class-string<Model>  $model
     * @param  list<int>|null  $branchIds
     * @return Builder<DocumentTax>
     */
    private function vat(string $model, string $table, CarbonImmutable $from, CarbonImmutable $until, ?array $branchIds): Builder
    {
        return $this->taxes($model, $table, $from, $until, $branchIds, [TaxType::Vat->value]);
    }

    /**
     * @param  class-string<Model>  $model
     * @param  list<int>|null  $branchIds
     * @param  list<string>  $types
     * @return Builder<DocumentTax>
     */
    private function taxes(string $model, string $table, CarbonImmutable $from, CarbonImmutable $until, ?array $branchIds, array $types): Builder
    {
        return DocumentTax::query()
            ->join("{$table} as d", fn ($join) => $join->on('d.id', '=', 'document_taxes.taxable_id')->where('document_taxes.taxable_type', (new $model)->getMorphClass()))
            ->whereIn('document_taxes.type', $types)
            ->where('d.status', 'posted')
            ->whereBetween('d.date', [$from->toDateString(), $until->toDateString()])
            ->when($branchIds !== null, fn ($query) => $query->whereIn('d.branch_id', $branchIds));
    }

    /**
     * Retur pembelian, kecuali dari faktur yang PPN-nya dikapitalisasi.
     *
     * @param  list<int>|null  $branchIds
     * @return Builder<DocumentTax>
     */
    private function purchaseReturnVat(CarbonImmutable $from, CarbonImmutable $until, ?array $branchIds): Builder
    {
        return $this->vat(PurchaseReturn::class, 'purchase_returns', $from, $until, $branchIds)
            ->join('purchase_invoices as i', 'i.id', '=', 'd.purchase_invoice_id')
            ->where('i.vat_capitalized', false);
    }
}

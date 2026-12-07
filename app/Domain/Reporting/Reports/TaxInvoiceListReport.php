<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\Reporting\DTOs\ReportColumn;
use App\Domain\Reporting\DTOs\ReportDocument;
use App\Domain\Reporting\DTOs\ReportRow;
use App\Domain\Reporting\DTOs\ReportSection;
use App\Domain\Reporting\Services\TaxReportService;
use App\Domain\Reporting\Support\ReportFilters;
use App\Models\User;
use App\Support\Money\Money;

/**
 * Daftar faktur pajak keluaran & masukan (PRD 9.4) untuk input ke sistem pajak; nota retur bernilai negatif.
 */
final class TaxInvoiceListReport extends AbstractReport
{
    public function __construct(private readonly TaxReportService $taxes) {}

    public static function key(): string
    {
        return 'faktur-pajak';
    }

    public function title(): string
    {
        return __('reports.titles.tax_invoices');
    }

    public function document(ReportFilters $filters, User $user): ReportDocument
    {
        [$from, $until] = $this->range($filters);
        $list = $this->taxes->taxInvoices($from, $until, $filters->branchScope($user));

        return new ReportDocument(
            title: $this->title(),
            subtitle: [$this->periodLabel($from, $until), $filters->branchLabel($user)],
            sections: [
                $this->section(__('reports.tax.output_invoices'), $list['output']),
                $this->section(__('reports.tax.input_invoices'), $list['input']),
            ],
        );
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function section(string $title, array $items): ReportSection
    {
        $rows = [];
        $base = Money::zero();
        $vat = Money::zero();

        foreach ($items as $item) {
            $number = $item['is_return'] ? __('reports.tax.return_of', ['number' => $item['number'], 'invoice' => $item['reference']]) : $item['number'];
            $rows[] = new ReportRow([
                $item['date']->format('d/m/Y'),
                $number,
                $item['tax_invoice_number'],
                $item['tax_invoice_date']?->format('d/m/Y'),
                $item['party'],
                $item['npwp'],
                $item['base'],
                $item['amount'],
            ]);
            $base = $base->plus($item['base']);
            $vat = $vat->plus($item['amount']);
        }

        if ($rows !== []) {
            $rows[] = ReportRow::total([__('accounting.reports.total'), null, null, null, null, null, $base, $vat]);
        }

        return new ReportSection($title, [
            ReportColumn::text(__('reports.columns.date')),
            ReportColumn::text(__('reports.columns.document')),
            ReportColumn::text(__('reports.tax.tax_invoice_number')),
            ReportColumn::text(__('reports.tax.tax_invoice_date')),
            ReportColumn::text(__('reports.columns.party')),
            ReportColumn::text(__('reports.columns.npwp')),
            ReportColumn::money(__('reports.tax.dpp')),
            ReportColumn::money(__('reports.tax.vat')),
        ], $rows, emptyText: __('reports.tax.empty'));
    }
}

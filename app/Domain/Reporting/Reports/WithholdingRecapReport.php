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
 * Rekap bukti potong PPh 23 / 4(2) (PRD 9.4): dipotong pihak lain (kredit pajak) dan yang kita potong (utang pajak).
 */
final class WithholdingRecapReport extends AbstractReport
{
    public function __construct(private readonly TaxReportService $taxes) {}

    public static function key(): string
    {
        return 'rekap-pph';
    }

    public function title(): string
    {
        return __('reports.titles.withholding_recap');
    }

    public function document(ReportFilters $filters, User $user): ReportDocument
    {
        [$from, $until] = $this->range($filters);
        $data = $this->taxes->withholdings($from, $until, $filters->branchScope($user));

        return new ReportDocument(
            title: $this->title(),
            subtitle: [$this->periodLabel($from, $until), $filters->branchLabel($user)],
            sections: [
                $this->section(__('reports.tax.withheld_by_others'), $data['withheld_by_others'], __('reports.tax.withheld_by_others_note')),
                $this->section(__('reports.tax.withheld_by_us'), $data['withheld_by_us'], null),
            ],
        );
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function section(string $title, array $items, ?string $note): ReportSection
    {
        $rows = [];
        $perType = [];

        foreach ($items as $item) {
            $rows[] = new ReportRow([
                $item['date']->format('d/m/Y'),
                $item['reference'] !== null ? "{$item['number']} ({$item['reference']})" : $item['number'],
                $item['party'],
                $item['npwp'],
                $item['type']->label(),
                $item['base'],
                $item['amount'],
            ]);
            $label = $item['type']->label();
            $perType[$label] = ($perType[$label] ?? Money::zero())->plus($item['amount']);
        }

        ksort($perType);

        foreach ($perType as $label => $amount) {
            $rows[] = ReportRow::subtotal([__('reports.tax.total_type', ['type' => $label]), null, null, null, null, null, $amount]);
        }

        return new ReportSection($title, [
            ReportColumn::text(__('reports.columns.date')),
            ReportColumn::text(__('reports.columns.document')),
            ReportColumn::text(__('reports.columns.party')),
            ReportColumn::text(__('reports.columns.npwp')),
            ReportColumn::text(__('reports.columns.tax_type')),
            ReportColumn::money(__('reports.tax.dpp')),
            ReportColumn::money(__('reports.tax.pph')),
        ], $rows, note: $note, emptyText: __('reports.tax.empty'));
    }
}

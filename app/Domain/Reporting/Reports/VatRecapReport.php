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
use App\Support\Formatting\TanggalIndonesia;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Rekap PPN per masa (PRD 9.4): keluaran − masukan = kurang (lebih) bayar. Lebih bayar tidak dikompensasikan
 * otomatis ke masa berikutnya (D-104).
 */
final class VatRecapReport extends AbstractReport
{
    public function __construct(private readonly TaxReportService $taxes) {}

    public static function key(): string
    {
        return 'rekap-ppn';
    }

    public function title(): string
    {
        return __('reports.titles.vat_recap');
    }

    public function document(ReportFilters $filters, User $user): ReportDocument
    {
        [$from, $until] = $this->range($filters, $this->today()->startOfYear());
        $months = $this->taxes->vatByMonth($from, $until, $filters->branchScope($user));

        $rows = [];
        $output = Money::zero();
        $input = Money::zero();

        foreach ($months as $month => $amounts) {
            $difference = $amounts['output']->minus($amounts['input']);
            $rows[] = new ReportRow([TanggalIndonesia::period(CarbonImmutable::parse($month.'-01')), $amounts['output'], $amounts['input'], $difference, $this->status($difference)]);
            $output = $output->plus($amounts['output']);
            $input = $input->plus($amounts['input']);
        }

        if ($rows !== []) {
            $rows[] = ReportRow::total([__('accounting.reports.total'), $output, $input, $output->minus($input), null]);
        }

        return new ReportDocument(
            title: $this->title(),
            subtitle: [$this->periodLabel($from, $until), $filters->branchLabel($user)],
            sections: [new ReportSection(null, [
                ReportColumn::text(__('reports.columns.tax_period')),
                ReportColumn::money(__('reports.tax.vat_output')),
                ReportColumn::money(__('reports.tax.vat_input')),
                ReportColumn::money(__('reports.tax.vat_difference')),
                ReportColumn::text(__('reports.columns.status')),
            ], $rows, note: __('reports.tax.vat_note'), emptyText: __('reports.tax.empty'))],
        );
    }

    private function status(Money $difference): string
    {
        return match (true) {
            $difference->isPositive() => __('reports.tax.underpaid'),
            $difference->isNegative() => __('reports.tax.overpaid'),
            default => __('reports.tax.nil'),
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Period\Exceptions\PeriodException;
use App\Domain\Period\Models\FiscalYear;
use App\Domain\Period\Services\PphFinalUmkmCalculator;
use App\Domain\Reporting\DTOs\ReportColumn;
use App\Domain\Reporting\DTOs\ReportDocument;
use App\Domain\Reporting\DTOs\ReportRow;
use App\Domain\Reporting\DTOs\ReportSection;
use App\Domain\Reporting\Support\ReportFilters;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Models\User;
use App\Support\Money\Money;
use App\Support\Quantity\Decimal;

/**
 * Rekap PPh Final UMKM per bulan (PRD 9.4) untuk satu tahun buku: omzet bruto, PPh, dan status jurnalnya (D-099).
 */
final class PphFinalUmkmRecapReport extends AbstractReport
{
    public function __construct(
        private readonly PphFinalUmkmCalculator $calculator,
        private readonly TaxSettingsService $settings,
    ) {}

    public static function key(): string
    {
        return 'rekap-pph-final';
    }

    public function title(): string
    {
        return __('reports.titles.pph_final_recap');
    }

    public function document(ReportFilters $filters, User $user): ReportDocument
    {
        $today = $this->today();
        $year = FiscalYear::query()->find($filters->int('fiscal_year_id'))
            ?? FiscalYear::query()->where('starts_on', '<=', $today->toDateString())->where('ends_on', '>=', $today->toDateString())->first()
            ?? FiscalYear::query()->orderByDesc('starts_on')->first();
        $branchIds = $filters->branchScope($user);

        $rows = [];
        $note = $this->settings->get()->pphFinalUmkmEnabled ? null : __('reports.tax.pph_final_disabled');
        $base = Money::zero();
        $tax = Money::zero();

        foreach ($year?->periods()->reorder()->orderBy('number')->get() ?? [] as $period) {
            if ($period->starts_on->greaterThan($today)) {
                break;
            }

            try {
                $result = $this->calculator->calculate($period);
            } catch (PeriodException $exception) {
                $note = $exception->getMessage();

                break;
            }

            $periodBase = $branchIds === null ? $result->base : Money::sum(array_map(fn (int $id): Money => $result->baseByBranch[$id] ?? Money::zero(), $branchIds));
            $periodTax = $branchIds === null ? $result->tax : Money::sum(array_map(fn (int $id): Money => $result->taxByBranch[$id] ?? Money::zero(), $branchIds));
            $journal = Journal::query()
                ->where('origin', JournalOrigin::PphFinalUmkm->value)
                ->whereBetween('date', [$period->starts_on->toDateString(), $period->ends_on->toDateString()])
                ->whereIn('status', [JournalStatus::Draft->value, JournalStatus::Posted->value])
                ->orderByDesc('id')
                ->first();

            $rows[] = new ReportRow([
                $period->label(),
                $periodBase,
                Decimal::display((string) $result->rate->rate).'%',
                $periodTax,
                match (true) {
                    $journal === null => __('reports.tax.journal_missing'),
                    $journal->status === JournalStatus::Posted => __('reports.tax.journal_posted', ['number' => $journal->number]),
                    default => __('reports.tax.journal_draft'),
                },
            ]);
            $base = $base->plus($periodBase);
            $tax = $tax->plus($periodTax);
        }

        if ($rows !== []) {
            $rows[] = ReportRow::total([__('accounting.reports.total'), $base, null, $tax, null]);
        }

        return new ReportDocument(
            title: $this->title(),
            subtitle: [__('reports.tax.fiscal_year', ['year' => $year?->name ?? '-']), $filters->branchLabel($user)],
            sections: [new ReportSection(null, [
                ReportColumn::text(__('reports.columns.tax_period')),
                ReportColumn::money(__('reports.tax.gross_revenue')),
                ReportColumn::text(__('reports.tax.rate')),
                ReportColumn::money(__('reports.tax.pph_final')),
                ReportColumn::text(__('reports.tax.journal')),
            ], $rows, note: $note, emptyText: __('reports.tax.empty'))],
        );
    }
}

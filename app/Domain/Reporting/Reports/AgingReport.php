<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\Reporting\DTOs\ReportColumn;
use App\Domain\Reporting\DTOs\ReportDocument;
use App\Domain\Reporting\DTOs\ReportRow;
use App\Domain\Reporting\DTOs\ReportSection;
use App\Domain\Reporting\Support\ReportFilters;
use App\Domain\Sales\Services\ReceivableService;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Ekspor umur piutang/utang (PRD 7.7, 12.2) per pihak dan kelompok umur.
 */
abstract class AgingReport extends AbstractReport
{
    /**
     * @param  list<int>|null  $branchIds
     * @return Collection<int, array{buckets: array<string, Money>, total: Money}>
     */
    abstract protected function rows(CarbonImmutable $asOf, ?array $branchIds): Collection;

    abstract protected function partyLabel(array $row): string;

    abstract protected function partyColumn(): string;

    public function document(ReportFilters $filters, User $user): ReportDocument
    {
        $asOf = $filters->date('as_of', $this->today());
        $totals = array_fill_keys(ReceivableService::AGING_BUCKETS, Money::zero());
        $rows = [];

        foreach ($this->rows($asOf, $filters->branchScope($user)) as $row) {
            $rows[] = new ReportRow([$this->partyLabel($row), ...array_values($row['buckets']), $row['total']]);

            foreach (ReceivableService::AGING_BUCKETS as $bucket) {
                $totals[$bucket] = $totals[$bucket]->plus($row['buckets'][$bucket]);
            }
        }

        if ($rows !== []) {
            $rows[] = ReportRow::total([__('accounting.reports.total'), ...array_values($totals), Money::sum($totals)]);
        }

        return new ReportDocument(
            title: $this->title(),
            subtitle: [$this->asOfLabel($asOf), $filters->branchLabel($user)],
            sections: [new ReportSection(null, [
                ReportColumn::text($this->partyColumn()),
                ...array_map(fn (string $bucket): ReportColumn => ReportColumn::money(__('sales.aging.'.$bucket)), ReceivableService::AGING_BUCKETS),
                ReportColumn::money(__('accounting.reports.total')),
            ], $rows)],
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\Reporting\DTOs\ReportColumn;
use App\Domain\Reporting\DTOs\ReportDocument;
use App\Domain\Reporting\DTOs\ReportRow;
use App\Domain\Reporting\DTOs\ReportSection;
use App\Domain\Reporting\Services\FinancialStatementService;
use App\Domain\Reporting\Support\ReportFilters;
use App\Models\User;

/**
 * Perubahan Ekuitas (PRD 12.1).
 */
final class EquityChangesReport extends AbstractReport
{
    public function __construct(private readonly FinancialStatementService $statements) {}

    public static function key(): string
    {
        return 'perubahan-ekuitas';
    }

    public function title(): string
    {
        return __('reports.titles.equity_changes');
    }

    public function document(ReportFilters $filters, User $user): ReportDocument
    {
        [$from, $until] = $this->range($filters, $this->statements->fiscalYearStart($this->today()));
        $equity = $this->statements->equityChanges($from, $until, $filters->branchScope($user));

        $rows = [ReportRow::subtotal([__('reports.equity.opening', ['date' => $from->subDay()->format('d/m/Y')]), $equity->opening])];

        foreach ($equity->movements->lines as $line) {
            $rows[] = new ReportRow(["{$line->account->code} · {$line->account->name}", $line->amount], indent: 1);
        }

        $rows[] = new ReportRow([$equity->netIncome->isNegative() ? __('reports.income.net_loss') : __('reports.income.net_profit'), $equity->netIncome], indent: 1);
        $rows[] = ReportRow::total([__('reports.equity.closing', ['date' => $until->format('d/m/Y')]), $equity->closing]);

        return new ReportDocument(
            title: $this->title(),
            subtitle: [$this->periodLabel($from, $until), $filters->branchLabel($user)],
            sections: [new ReportSection(
                null,
                [ReportColumn::text(__('reports.columns.description')), ReportColumn::money(__('reports.columns.amount'))],
                $rows,
                note: __('reports.equity.note'),
            )],
        );
    }
}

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
 * Laba Rugi (PRD 12.1): pendapatan − HPP = laba kotor; − beban = laba usaha; ± non-operasional = laba bersih.
 */
final class IncomeStatementReport extends AbstractReport
{
    public function __construct(private readonly FinancialStatementService $statements) {}

    public static function key(): string
    {
        return 'laba-rugi';
    }

    public function title(): string
    {
        return __('reports.titles.income_statement');
    }

    public function document(ReportFilters $filters, User $user): ReportDocument
    {
        [$from, $until] = $this->range($filters, $this->statements->fiscalYearStart($this->today()));
        $income = $this->statements->incomeStatement($from, $until, $filters->branchScope($user));
        $net = $income->netIncome();

        $rows = [
            ReportRow::heading([__('reports.income.revenue'), null]),
            ...$this->groupRows($income->revenue, __('reports.income.total_revenue')),
            ReportRow::heading([__('reports.income.cogs'), null]),
            ...$this->groupRows($income->cogs, __('reports.income.total_cogs')),
            ReportRow::total([__('reports.income.gross_profit'), $income->grossProfit()]),
            ReportRow::heading([__('reports.income.expenses'), null]),
            ...$this->groupRows($income->expenses, __('reports.income.total_expenses')),
            ReportRow::total([__('reports.income.operating_profit'), $income->operatingProfit()]),
            ReportRow::heading([__('reports.income.other_income'), null]),
            ...$this->groupRows($income->otherIncome, __('reports.income.total_other_income')),
            ReportRow::heading([__('reports.income.other_expenses'), null]),
            ...$this->groupRows($income->otherExpenses, __('reports.income.total_other_expenses')),
            ReportRow::total([$net->isNegative() ? __('reports.income.net_loss') : __('reports.income.net_profit'), $net]),
        ];

        return new ReportDocument(
            title: $this->title(),
            subtitle: [$this->periodLabel($from, $until), $filters->branchLabel($user)],
            sections: [new ReportSection(null, [ReportColumn::text(__('reports.columns.description')), ReportColumn::money(__('reports.columns.amount'))], $rows)],
        );
    }
}

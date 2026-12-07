<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\Accounting\Enums\AccountType;
use App\Domain\Reporting\DTOs\ReportColumn;
use App\Domain\Reporting\DTOs\ReportDocument;
use App\Domain\Reporting\DTOs\ReportRow;
use App\Domain\Reporting\DTOs\ReportSection;
use App\Domain\Reporting\DTOs\StatementGroup;
use App\Domain\Reporting\Services\FinancialStatementService;
use App\Domain\Reporting\Support\ReportFilters;
use App\Models\User;

/**
 * Neraca (PRD 12.1) per tanggal, termasuk laba tahun berjalan yang dihitung dinamis (D-101).
 */
final class BalanceSheetReport extends AbstractReport
{
    public function __construct(private readonly FinancialStatementService $statements) {}

    public static function key(): string
    {
        return 'neraca';
    }

    public function title(): string
    {
        return __('reports.titles.balance_sheet');
    }

    public function document(ReportFilters $filters, User $user): ReportDocument
    {
        $asOf = $filters->date('as_of', $this->today());
        $sheet = $this->statements->balanceSheet($asOf, $filters->branchScope($user));

        $rows = [
            ReportRow::heading([AccountType::Asset->label(), null]),
            ...$this->sideRows($sheet->assets),
            ReportRow::total([__('reports.balance.total_assets'), $sheet->totalAssets()]),
            ReportRow::heading([AccountType::Liability->label(), null]),
            ...$this->sideRows($sheet->liabilities),
            ReportRow::subtotal([__('reports.balance.total_liabilities'), $sheet->totalLiabilities()]),
            ReportRow::heading([AccountType::Equity->label(), null]),
        ];

        foreach ($sheet->equity->lines as $line) {
            $rows[] = new ReportRow(["{$line->account->code} · {$line->account->name}", $line->amount], indent: 1);
        }

        if (! $sheet->priorUnclosedEarnings->isZero()) {
            $rows[] = new ReportRow([__('reports.balance.prior_unclosed'), $sheet->priorUnclosedEarnings], indent: 1);
        }

        $rows[] = new ReportRow([__('reports.balance.current_year_earnings'), $sheet->currentYearEarnings], indent: 1);
        $rows[] = ReportRow::subtotal([__('reports.balance.total_equity'), $sheet->totalEquity()]);

        if (! $sheet->interBranch->isZero()) {
            $rows[] = ReportRow::subtotal([__('reports.balance.inter_branch'), $sheet->interBranch]);
        }

        $rows[] = ReportRow::total([__('reports.balance.total_liabilities_equity'), $sheet->totalLiabilitiesAndEquity()]);

        $balanced = $sheet->isBalanced();

        return new ReportDocument(
            title: $this->title(),
            subtitle: [$this->asOfLabel($asOf), $filters->branchLabel($user)],
            sections: [new ReportSection(
                null,
                [ReportColumn::text(__('reports.columns.description')), ReportColumn::money(__('reports.columns.amount'))],
                $rows,
                note: ! $sheet->interBranch->isZero() ? __('reports.balance.inter_branch_note') : null,
            )],
            badges: [($balanced ? __('accounting.reports.balanced') : __('accounting.reports.unbalanced')) => $balanced ? 'success' : 'danger'],
        );
    }

    /**
     * @param  list<StatementGroup>  $groups
     * @return list<ReportRow>
     */
    private function sideRows(array $groups): array
    {
        $rows = [];

        foreach ($groups as $group) {
            if ($group->label === null) {
                foreach ($group->lines as $line) {
                    $rows[] = new ReportRow(["{$line->account->code} · {$line->account->name}", $line->amount], indent: 1);
                }

                continue;
            }

            $rows[] = new ReportRow([$group->label, null], indent: 1);
            $rows = [...$rows, ...$this->groupRows($group, __('reports.balance.total_group', ['group' => $group->label]), indent: 2)];
        }

        return $rows;
    }
}

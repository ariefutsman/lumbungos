<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\Accounting\Enums\CashFlowCategory;
use App\Domain\Reporting\DTOs\ReportColumn;
use App\Domain\Reporting\DTOs\ReportDocument;
use App\Domain\Reporting\DTOs\ReportRow;
use App\Domain\Reporting\DTOs\ReportSection;
use App\Domain\Reporting\Services\FinancialStatementService;
use App\Domain\Reporting\Support\ReportFilters;
use App\Models\User;

/**
 * Arus Kas metode langsung (PRD 12.1, D-102).
 */
final class CashFlowReport extends AbstractReport
{
    public function __construct(private readonly FinancialStatementService $statements) {}

    public static function key(): string
    {
        return 'arus-kas';
    }

    public function title(): string
    {
        return __('reports.titles.cash_flow');
    }

    public function document(ReportFilters $filters, User $user): ReportDocument
    {
        [$from, $until] = $this->range($filters);
        $flow = $this->statements->cashFlow($from, $until, $filters->branchScope($user));

        $rows = [ReportRow::subtotal([__('reports.cash_flow.opening'), $flow->opening])];

        foreach (CashFlowCategory::cases() as $category) {
            $rows[] = ReportRow::heading([__('reports.cash_flow.activity', ['category' => mb_strtolower($category->label())]), null]);
            $group = $flow->category($category);

            foreach ($group->lines as $line) {
                $rows[] = new ReportRow([$line->account->name, $line->amount], indent: 1);
            }

            $rows[] = ReportRow::subtotal([__('reports.cash_flow.net_activity', ['category' => mb_strtolower($category->label())]), $group->total]);
        }

        if (! $flow->interBranch->isZero()) {
            $rows[] = ReportRow::subtotal([__('reports.cash_flow.inter_branch'), $flow->interBranch]);
        }

        $rows[] = ReportRow::subtotal([__('reports.cash_flow.net_change'), $flow->netChange()]);
        $rows[] = ReportRow::total([__('reports.cash_flow.closing'), $flow->closing]);

        return new ReportDocument(
            title: $this->title(),
            subtitle: [$this->periodLabel($from, $until), $filters->branchLabel($user)],
            sections: [new ReportSection(
                null,
                [ReportColumn::text(__('reports.columns.description')), ReportColumn::money(__('reports.columns.amount'))],
                $rows,
                note: __('reports.cash_flow.note'),
            )],
            badges: $flow->reconciles() ? [__('reports.cash_flow.reconciled') => 'success'] : [__('reports.cash_flow.not_reconciled') => 'danger'],
        );
    }
}

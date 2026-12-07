<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\Accounting\Services\LedgerService;
use App\Domain\Reporting\DTOs\ReportColumn;
use App\Domain\Reporting\DTOs\ReportDocument;
use App\Domain\Reporting\DTOs\ReportRow;
use App\Domain\Reporting\DTOs\ReportSection;
use App\Domain\Reporting\Support\ReportFilters;
use App\Models\User;

/**
 * Ekspor Neraca Saldo (PRD 12.1).
 */
final class TrialBalanceReport extends AbstractReport
{
    public function __construct(private readonly LedgerService $ledger) {}

    public static function key(): string
    {
        return 'neraca-saldo';
    }

    public function title(): string
    {
        return __('accounting.reports.trial_balance');
    }

    public function document(ReportFilters $filters, User $user): ReportDocument
    {
        $asOf = $filters->date('as_of', $this->today());
        $report = $this->ledger->trialBalance($asOf, $filters->branchScope($user), $filters->bool('include_zero'));
        $rows = [];

        foreach ($report->rows as $row) {
            $rows[] = new ReportRow([
                $row->account->code,
                $row->account->name,
                $row->debit()->isZero() ? null : $row->debit(),
                $row->credit()->isZero() ? null : $row->credit(),
            ]);
        }

        $rows[] = ReportRow::total([__('accounting.reports.total'), null, $report->totalDebit, $report->totalCredit]);

        return new ReportDocument(
            title: $this->title(),
            subtitle: [$this->asOfLabel($asOf), $filters->branchLabel($user)],
            sections: [new ReportSection(null, [
                ReportColumn::text(__('accounting.account.fields.code')),
                ReportColumn::text(__('accounting.account.fields.name')),
                ReportColumn::money(__('accounting.journal.fields.debit')),
                ReportColumn::money(__('accounting.journal.fields.credit')),
            ], $rows)],
            badges: [($report->isBalanced() ? __('accounting.reports.balanced') : __('accounting.reports.unbalanced')) => $report->isBalanced() ? 'success' : 'danger'],
        );
    }
}

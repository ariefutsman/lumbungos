<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Services\LedgerService;
use App\Domain\Reporting\DTOs\ReportColumn;
use App\Domain\Reporting\DTOs\ReportDocument;
use App\Domain\Reporting\DTOs\ReportRow;
use App\Domain\Reporting\DTOs\ReportSection;
use App\Domain\Reporting\Services\AccountBalanceService;
use App\Domain\Reporting\Support\ReportFilters;
use App\Models\User;

/**
 * Ekspor Jurnal Umum (PRD 12.1): semua jurnal dalam rentang dengan baris debit/kredit.
 */
final class GeneralJournalReport extends AbstractReport
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly AccountBalanceService $balances,
    ) {}

    public static function key(): string
    {
        return 'jurnal-umum';
    }

    public function title(): string
    {
        return __('accounting.reports.general_journal');
    }

    public function estimateRows(ReportFilters $filters, User $user): int
    {
        [$from, $until] = $this->range($filters);

        return $this->balances->lines($filters->branchScope($user))
            ->whereBetween('journal_lines.date', [$from->toDateString(), $until->toDateString()])
            ->count();
    }

    public function document(ReportFilters $filters, User $user): ReportDocument
    {
        [$from, $until] = $this->range($filters);
        $branches = $filters->branchScope($user);
        $rows = [];
        $page = 1;

        do {
            $journals = $this->ledger->journals($from, $until, $branches, 500, $page);

            /** @var Journal $journal */
            foreach ($journals->items() as $journal) {
                foreach ($journal->lines as $index => $line) {
                    $rows[] = new ReportRow([
                        $index === 0 ? $journal->date->format('d/m/Y') : null,
                        $index === 0 ? $journal->number : null,
                        $index === 0 ? $journal->description : null,
                        "{$line->account->code} · {$line->account->name}",
                        $line->debit->isZero() ? null : $line->debit,
                        $line->credit->isZero() ? null : $line->credit,
                    ]);
                }
            }

            $page++;
        } while ($journals->hasMorePages());

        $totals = $this->ledger->totals($from, $until, $branches);

        if ($rows !== []) {
            $rows[] = ReportRow::total([__('accounting.reports.total'), null, null, null, $totals['debit'], $totals['credit']]);
        }

        return new ReportDocument(
            title: $this->title(),
            subtitle: [$this->periodLabel($from, $until), $filters->branchLabel($user)],
            sections: [new ReportSection(null, [
                ReportColumn::text(__('reports.columns.date')),
                ReportColumn::text(__('accounting.journal.fields.number')),
                ReportColumn::text(__('accounting.journal.fields.description')),
                ReportColumn::text(__('accounting.reports.filters.account')),
                ReportColumn::money(__('accounting.journal.fields.debit')),
                ReportColumn::money(__('accounting.journal.fields.credit')),
            ], $rows, emptyText: __('accounting.reports.empty'))],
            badges: $totals['debit']->isEqualTo($totals['credit']) ? [] : [__('accounting.reports.unbalanced') => 'danger'],
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\Accounting\Enums\NormalBalance;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Services\LedgerService;
use App\Domain\Reporting\DTOs\ReportColumn;
use App\Domain\Reporting\DTOs\ReportDocument;
use App\Domain\Reporting\DTOs\ReportRow;
use App\Domain\Reporting\DTOs\ReportSection;
use App\Domain\Reporting\Services\AccountBalanceService;
use App\Domain\Reporting\Support\ReportFilters;
use App\Models\User;
use App\Support\Money\Money;

/**
 * Ekspor Buku Besar satu akun (PRD 12.1): saldo awal, mutasi dengan saldo berjalan, saldo akhir.
 * Saldo mengikuti saldo normal akun, sama seperti tampilan di layar.
 */
final class GeneralLedgerReport extends AbstractReport
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly AccountBalanceService $balances,
    ) {}

    public static function key(): string
    {
        return 'buku-besar';
    }

    public function title(): string
    {
        return __('accounting.reports.general_ledger');
    }

    public function estimateRows(ReportFilters $filters, User $user): int
    {
        [$from, $until] = $this->range($filters);

        return $this->balances->lines($filters->branchScope($user))
            ->where('journal_lines.account_id', (int) $filters->int('account_id'))
            ->whereBetween('journal_lines.date', [$from->toDateString(), $until->toDateString()])
            ->count();
    }

    public function document(ReportFilters $filters, User $user): ReportDocument
    {
        [$from, $until] = $this->range($filters);
        $account = Account::query()->withTrashed()->find($filters->int('account_id'));
        $columns = [
            ReportColumn::text(__('reports.columns.date')),
            ReportColumn::text(__('accounting.journal.fields.number')),
            ReportColumn::text(__('accounting.journal.fields.description')),
            ReportColumn::money(__('accounting.journal.fields.debit')),
            ReportColumn::money(__('accounting.journal.fields.credit')),
            ReportColumn::money(__('accounting.reports.balance')),
        ];

        if ($account === null || $account->is_header) {
            return new ReportDocument($this->title(), [$this->periodLabel($from, $until)], [new ReportSection(null, $columns, [], emptyText: __('accounting.reports.choose_account'))]);
        }

        $sign = fn (Money $balance): Money => $account->normal_balance === NormalBalance::Credit ? $balance->negated() : $balance;
        $branches = $filters->branchScope($user);
        $result = $this->ledger->ledger($account, $from, $until, $branches, 1000, 1);
        $rows = [ReportRow::subtotal([__('accounting.reports.opening_balance'), null, null, null, null, $sign($result->opening)])];
        $page = 1;

        while (true) {
            foreach ($result->rows->items() as $row) {
                $rows[] = new ReportRow([
                    $row->date->format('d/m/Y'),
                    $row->number,
                    $row->memo ?: $row->description,
                    $row->debit->isZero() ? null : $row->debit,
                    $row->credit->isZero() ? null : $row->credit,
                    $sign($row->balance),
                ]);
            }

            if (! $result->rows->hasMorePages()) {
                break;
            }

            $result = $this->ledger->ledger($account, $from, $until, $branches, 1000, ++$page);
        }

        $rows[] = ReportRow::total([__('accounting.reports.closing_balance'), null, null, $result->totalDebit, $result->totalCredit, $sign($result->closing)]);

        return new ReportDocument(
            title: $this->title(),
            subtitle: ["{$account->code} · {$account->name}", $this->periodLabel($from, $until), $filters->branchLabel($user)],
            sections: [new ReportSection(null, $columns, $rows)],
        );
    }
}

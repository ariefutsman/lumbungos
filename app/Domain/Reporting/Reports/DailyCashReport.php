<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Reports;

use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Reporting\DTOs\ReportColumn;
use App\Domain\Reporting\DTOs\ReportDocument;
use App\Domain\Reporting\DTOs\ReportRow;
use App\Domain\Reporting\DTOs\ReportSection;
use App\Domain\Reporting\Services\AccountBalanceService;
use App\Domain\Reporting\Support\ReportFilters;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Kas & bank harian (PRD 12.2): saldo awal, masuk, keluar, saldo akhir per hari untuk rekening kas/bank
 * yang boleh diakses (satu rekening atau semua).
 */
final class DailyCashReport extends AbstractReport
{
    public function __construct(private readonly AccountBalanceService $balances) {}

    public static function key(): string
    {
        return 'kas-harian';
    }

    public function title(): string
    {
        return __('reports.titles.daily_cash');
    }

    public function authorize(User $user): bool
    {
        return $user->can(Permission::CashView->value);
    }

    public function document(ReportFilters $filters, User $user): ReportDocument
    {
        [$from, $until] = $this->range($filters);
        $branchIds = $filters->branchScope($user);
        $accounts = CashBankAccount::query()
            ->accessibleBy($user)
            ->with('account')
            ->when($filters->int('cash_bank_account_id') !== null, fn ($query) => $query->whereKey($filters->int('cash_bank_account_id')))
            ->get();
        $accountIds = $accounts->pluck('account_id')->map(fn ($id): int => (int) $id)->all();

        $openingBalances = $this->balances->balancesAsOf($from->subDay(), $branchIds);
        $balance = Money::sum(array_map(fn (int $id): Money => $openingBalances[$id] ?? Money::zero(), $accountIds));

        $days = $this->balances->lines($branchIds)
            ->whereIn('journal_lines.account_id', $accountIds)
            ->whereBetween('journal_lines.date', [$from->toDateString(), $until->toDateString()])
            ->groupBy('journal_lines.date')
            ->orderBy('journal_lines.date')
            ->selectRaw('journal_lines.date, SUM(journal_lines.debit) AS cash_in, SUM(journal_lines.credit) AS cash_out')
            ->toBase()
            ->get();

        $rows = [];
        $totalIn = Money::zero();
        $totalOut = Money::zero();
        $opening = $balance;

        foreach ($days as $day) {
            $in = Money::of((string) $day->cash_in);
            $out = Money::of((string) $day->cash_out);
            $closing = $balance->plus($in)->minus($out);
            $rows[] = new ReportRow([CarbonImmutable::parse($day->date)->format('d/m/Y'), $balance, $in, $out, $closing]);
            $balance = $closing;
            $totalIn = $totalIn->plus($in);
            $totalOut = $totalOut->plus($out);
        }

        $rows[] = ReportRow::total([__('accounting.reports.total'), $opening, $totalIn, $totalOut, $balance]);
        $selected = $filters->int('cash_bank_account_id') !== null ? $accounts->first()?->account : null;

        return new ReportDocument(
            title: $this->title(),
            subtitle: [
                $this->periodLabel($from, $until),
                $filters->branchLabel($user),
                $selected !== null ? "{$selected->code} · {$selected->name}" : __('reports.cash.all_accounts'),
            ],
            sections: [new ReportSection(null, [
                ReportColumn::text(__('reports.columns.date')),
                ReportColumn::money(__('accounting.reports.opening_balance')),
                ReportColumn::money(__('reports.columns.cash_in')),
                ReportColumn::money(__('reports.columns.cash_out')),
                ReportColumn::money(__('accounting.reports.closing_balance')),
            ], $rows, note: __('reports.cash.note'))],
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Accounting\Enums\AccountMappingKey;
use App\Domain\Accounting\Enums\AccountType;
use App\Domain\Accounting\Enums\CashFlowCategory;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Services\AccountMappingService;
use App\Domain\Period\Models\FiscalYear;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Period\Services\YearClosingService;
use App\Domain\Reporting\DTOs\BalanceSheet;
use App\Domain\Reporting\DTOs\CashFlowStatement;
use App\Domain\Reporting\DTOs\EquityStatement;
use App\Domain\Reporting\DTOs\IncomeStatement;
use App\Domain\Reporting\DTOs\StatementGroup;
use App\Domain\Reporting\DTOs\StatementLine;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Laporan keuangan utama (PRD 12.1): Laba Rugi, Neraca, Arus Kas (metode langsung), Perubahan Ekuitas.
 * Jurnal penutup tahun dan pembaliknya tidak dihitung sebagai laba/rugi (D-098, D-100).
 */
final class FinancialStatementService
{
    /** @var Collection<int, Account>|null */
    private ?Collection $accounts = null;

    public function __construct(
        private readonly AccountBalanceService $balances,
        private readonly PeriodService $periods,
        private readonly AccountMappingService $mappings,
    ) {}

    /**
     * @param  list<int>|null  $branchIds
     */
    public function incomeStatement(CarbonImmutable $from, CarbonImmutable $to, ?array $branchIds = null): IncomeStatement
    {
        $movements = $this->balances->movements($from, $to, $branchIds, excludeClosing: true);

        $group = fn (AccountType $type, bool $creditPositive): StatementGroup => StatementGroup::of(
            $type->label(),
            $this->lines($movements, fn (Account $account): bool => $account->type === $type, $creditPositive),
        );

        return new IncomeStatement(
            from: $from,
            to: $to,
            revenue: $group(AccountType::Revenue, true),
            cogs: $group(AccountType::Cogs, false),
            expenses: $group(AccountType::Expense, false),
            otherIncome: $group(AccountType::OtherIncome, true),
            otherExpenses: $group(AccountType::OtherExpense, false),
        );
    }

    /**
     * @param  list<int>|null  $branchIds
     */
    public function balanceSheet(CarbonImmutable $asOf, ?array $branchIds = null): BalanceSheet
    {
        $yearStart = $this->fiscalYearStart($asOf);
        $balances = $this->balances->balancesAsOf($asOf, $branchIds);

        // Jurnal penutup tahun yang jatuh di tahun buku berjalan dikeluarkan: laba tahun ini tetap tampil sebagai
        // "Laba tahun berjalan" sampai tahun berikutnya dimulai.
        foreach ($this->balances->closingMovements($yearStart, $asOf, $branchIds) as $accountId => $movement) {
            $balances[$accountId] = ($balances[$accountId] ?? Money::zero())->minus($movement);
        }

        $nominal = Money::zero();
        $all = Money::zero();

        foreach ($balances as $accountId => $balance) {
            $all = $all->plus($balance);
            $account = $this->account($accountId);

            if ($account !== null && in_array($account->type, YearClosingService::NOMINAL_TYPES, true)) {
                $nominal = $nominal->plus($balance);
            }
        }

        $currentYear = $this->incomeStatement($yearStart, $asOf, $branchIds)->netIncome();
        $priorUnclosed = $nominal->negated()->minus($currentYear);

        return new BalanceSheet(
            asOf: $asOf,
            fiscalYearStart: $yearStart,
            assets: $this->groups($balances, AccountType::Asset, creditPositive: false),
            liabilities: $this->groups($balances, AccountType::Liability, creditPositive: true),
            equity: StatementGroup::of(AccountType::Equity->label(), $this->lines(
                $balances,
                fn (Account $account): bool => $account->type === AccountType::Equity,
                creditPositive: true,
            )),
            currentYearEarnings: $currentYear,
            priorUnclosedEarnings: $priorUnclosed,
            // Jumlah semua saldo = 0 untuk seluruh cabang; per cabang sisanya adalah selisih jurnal antar cabang.
            interBranch: $all,
        );
    }

    /**
     * Arus kas metode langsung dari jurnal yang menyentuh akun kas/bank (D-102). Baris non-kas yang saling
     * meniadakan dalam satu jurnal (mis. HPP ↔ persediaan pada penjualan tunai) tidak ditampilkan.
     *
     * @param  list<int>|null  $branchIds
     */
    public function cashFlow(CarbonImmutable $from, CarbonImmutable $to, ?array $branchIds = null): CashFlowStatement
    {
        $cashIds = $this->allAccounts()->filter(fn (Account $account): bool => $account->is_cash_bank)->keys()->all();
        $opening = $this->cashBalance($cashIds, $from->subDay(), $branchIds);
        $closing = $this->cashBalance($cashIds, $to, $branchIds);

        /** @var array<string, array<int, Money>> $perCategory */
        $perCategory = array_fill_keys(array_map(fn (CashFlowCategory $category): string => $category->value, CashFlowCategory::cases()), []);
        $interBranch = Money::zero();

        $journalIds = $this->balances->lines($branchIds)
            ->whereBetween('journal_lines.date', [$from->toDateString(), $to->toDateString()])
            ->whereIn('journal_lines.account_id', $cashIds)
            ->distinct()
            ->orderBy('journal_lines.journal_id')
            ->pluck('journal_lines.journal_id')
            ->all();

        foreach (array_chunk($journalIds, 500) as $chunk) {
            $lines = $this->balances->lines($branchIds)
                ->whereIn('journal_lines.journal_id', $chunk)
                ->whereBetween('journal_lines.date', [$from->toDateString(), $to->toDateString()])
                ->orderBy('journal_lines.journal_id')
                ->orderBy('journal_lines.id')
                ->get(['journal_lines.journal_id', 'journal_lines.account_id', 'journal_lines.debit', 'journal_lines.credit'])
                ->groupBy('journal_id');

            foreach ($lines as $journalLines) {
                $cash = Money::zero();
                $counter = [];

                foreach ($journalLines as $line) {
                    $amount = Money::of($line->credit->toDecimalString())->minus($line->debit->toDecimalString());

                    if (in_array((int) $line->account_id, $cashIds, true)) {
                        $cash = $cash->minus($amount);
                    } else {
                        $counter[] = ['account_id' => (int) $line->account_id, 'amount' => $amount];
                    }
                }

                if ($cash->isZero()) {
                    continue;
                }

                $remaining = Money::zero();

                foreach ($this->cancelPairs($counter) as $item) {
                    $category = $this->account($item['account_id'])?->cash_flow_category->value ?? CashFlowCategory::Operating->value;
                    $perCategory[$category][$item['account_id']] = ($perCategory[$category][$item['account_id']] ?? Money::zero())->plus($item['amount']);
                    $remaining = $remaining->plus($item['amount']);
                }

                $interBranch = $interBranch->plus($cash->minus($remaining));
            }
        }

        $categories = [];

        foreach (CashFlowCategory::cases() as $category) {
            $lines = [];

            foreach ($perCategory[$category->value] as $accountId => $amount) {
                if (! $amount->isZero()) {
                    $lines[] = new StatementLine($this->account($accountId), $amount);
                }
            }

            usort($lines, fn (StatementLine $a, StatementLine $b): int => strcmp($a->account->code, $b->account->code));
            $categories[$category->value] = StatementGroup::of($category->label(), $lines);
        }

        return new CashFlowStatement($from, $to, $opening, $categories, $interBranch, $closing);
    }

    /**
     * @param  list<int>|null  $branchIds
     */
    public function equityChanges(CarbonImmutable $from, CarbonImmutable $to, ?array $branchIds = null): EquityStatement
    {
        $movements = $this->balances->movements($from, $to, $branchIds, excludeClosing: true);

        return new EquityStatement(
            from: $from,
            to: $to,
            opening: $this->totalEquity($from->subDay(), $branchIds),
            movements: StatementGroup::of(null, $this->lines($movements, fn (Account $account): bool => $account->type === AccountType::Equity, creditPositive: true)),
            netIncome: $this->incomeStatement($from, $to, $branchIds)->netIncome(),
            closing: $this->totalEquity($to, $branchIds),
        );
    }

    public function fiscalYearStart(CarbonImmutable $date): CarbonImmutable
    {
        $year = FiscalYear::query()
            ->where('starts_on', '<=', $date->toDateString())
            ->where('ends_on', '>=', $date->toDateString())
            ->first();

        return $year !== null ? CarbonImmutable::parse($year->starts_on->toDateString()) : $this->periods->fiscalYearStartFor($date);
    }

    public function currentYearEarningsAccountId(): ?int
    {
        return $this->mappings->accountId(AccountMappingKey::CurrentYearEarnings);
    }

    /**
     * Ekuitas total (akun ekuitas + laba/rugi yang belum ditutup) per tanggal, positif = kredit.
     *
     * @param  list<int>|null  $branchIds
     */
    private function totalEquity(CarbonImmutable $asOf, ?array $branchIds): Money
    {
        $total = Money::zero();

        foreach ($this->balances->balancesAsOf($asOf, $branchIds) as $accountId => $balance) {
            $account = $this->account($accountId);

            if ($account !== null && ($account->type === AccountType::Equity || in_array($account->type, YearClosingService::NOMINAL_TYPES, true))) {
                $total = $total->minus($balance);
            }
        }

        return $total;
    }

    /**
     * Membatalkan pasangan baris non-kas bernilai sama dan berlawanan tanda (mis. HPP ↔ persediaan).
     *
     * @param  list<array{account_id: int, amount: Money}>  $items
     * @return list<array{account_id: int, amount: Money}>
     */
    private function cancelPairs(array $items): array
    {
        $count = count($items);

        for ($i = 0; $i < $count; $i++) {
            if (! isset($items[$i]) || $items[$i]['amount']->isZero()) {
                continue;
            }

            for ($j = $i + 1; $j < $count; $j++) {
                if (isset($items[$j]) && $items[$j]['amount']->plus($items[$i]['amount'])->isZero()) {
                    unset($items[$i], $items[$j]);

                    break;
                }
            }
        }

        return array_values(array_filter($items, fn (array $item): bool => ! $item['amount']->isZero()));
    }

    /**
     * @param  list<int>  $cashIds
     * @param  list<int>|null  $branchIds
     */
    private function cashBalance(array $cashIds, CarbonImmutable $asOf, ?array $branchIds): Money
    {
        $balances = $this->balances->balancesAsOf($asOf, $branchIds);

        return Money::sum(array_map(fn (int $id): Money => $balances[$id] ?? Money::zero(), $cashIds));
    }

    /**
     * @param  array<int, Money>  $balances
     * @return list<StatementGroup>
     */
    private function groups(array $balances, AccountType $type, bool $creditPositive): array
    {
        $lines = $this->lines($balances, fn (Account $account): bool => $account->type === $type, $creditPositive);
        $grouped = [];

        foreach ($lines as $line) {
            $group = $this->subgroup($line->account);
            $grouped[$group?->code ?? ''][] = $line;
        }

        ksort($grouped, SORT_STRING);
        $result = [];

        foreach ($grouped as $code => $groupLines) {
            $result[] = StatementGroup::of($code === '' ? null : $this->allAccounts()->firstWhere('code', $code)?->name, $groupLines);
        }

        return $result;
    }

    /**
     * Header tingkat kedua (anak langsung header akar), mis. "Aset Lancar"; null bila akun langsung di bawah akar.
     */
    private function subgroup(Account $account): ?Account
    {
        $chain = [];
        $current = $account;

        while ($current->parent_id !== null && ($parent = $this->account($current->parent_id)) !== null) {
            $chain[] = $parent;
            $current = $parent;
        }

        // $chain: [induk langsung, ..., akar]
        return count($chain) >= 2 ? $chain[count($chain) - 2] : null;
    }

    /**
     * @param  array<int, Money>  $amounts  account_id → debit − kredit
     * @param  callable(Account): bool  $filter
     * @return list<StatementLine>
     */
    private function lines(array $amounts, callable $filter, bool $creditPositive): array
    {
        $lines = [];

        foreach ($amounts as $accountId => $amount) {
            $account = $this->account($accountId);

            if ($account === null || $amount->isZero() || ! $filter($account)) {
                continue;
            }

            $lines[] = new StatementLine($account, $creditPositive ? $amount->negated() : $amount);
        }

        usort($lines, fn (StatementLine $a, StatementLine $b): int => strcmp($a->account->code, $b->account->code));

        return $lines;
    }

    private function account(int $id): ?Account
    {
        return $this->allAccounts()->get($id);
    }

    /**
     * @return Collection<int, Account>
     */
    private function allAccounts(): Collection
    {
        return $this->accounts ??= Account::query()->withTrashed()->orderBy('code')->get()->keyBy('id');
    }
}

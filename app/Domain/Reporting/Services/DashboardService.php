<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Accounting\Enums\AccountType;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Inventory\Enums\ProductType;
use App\Domain\Inventory\Models\StockBalance;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Reporting\Support\ReportFilters;
use App\Domain\Sales\Enums\SalesInvoiceKind;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesInvoiceLine;
use App\Domain\Sales\Models\SalesReturnLine;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Models\User;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Data dasbor (PRD 12.3, DESIGN 6). Semua angka mengikuti cabang yang boleh diakses user dan filter cabang.
 * Penjualan = DPP faktur posted (tanpa saldo awal) − retur, sama dengan Laporan Penjualan (D-103).
 */
final class DashboardService
{
    public function __construct(
        private readonly DashboardCache $cache,
        private readonly CurrentCompany $currentCompany,
        private readonly AccountBalanceService $balances,
        private readonly FinancialStatementService $statements,
        private readonly PeriodService $periods,
    ) {}

    public function today(): CarbonImmutable
    {
        return $this->periods->today();
    }

    /**
     * @return list<int>|null
     */
    public function branchScope(User $user, ?int $branchId): ?array
    {
        return ReportFilters::of(['branch_id' => $branchId])->branchScope($user);
    }

    /**
     * @return array{cash: Money, cash_accounts: int, cash_branches: int, sales: Money, sales_previous: Money, profit: Money, revenue: Money,
     *     receivable_due: Money, receivable_due_count: int, payable_due: Money, payable_due_count: int}
     */
    public function summary(User $user, ?int $branchId, CarbonImmutable $month): array
    {
        return $this->remember('summary', [$user->id, $branchId, $month->format('Y-m'), $this->today()->toDateString()], function () use ($user, $branchId, $month): array {
            $branches = $this->branchScope($user, $branchId);
            $start = $month->startOfMonth();
            $end = $month->endOfMonth();
            $today = $this->today();
            $asOf = $end->lessThan($today) ? $end : $today;

            $cashAccounts = CashBankAccount::query()->accessibleBy($user)
                ->when($branchId !== null, fn ($query) => $query->where(fn ($inner) => $inner->whereNull('branch_id')->orWhere('branch_id', $branchId)))
                ->pluck('account_id')->map(fn ($id): int => (int) $id)->all();
            $balances = $this->balances->balancesAsOf($asOf, $branches);
            $income = $this->statements->incomeStatement($start, $end, $branches);

            $receivables = SalesInvoice::query()
                ->where('status', 'posted')
                ->where('amount_due', '>', 0)
                ->where('due_date', '<', $today->toDateString())
                ->when($branches !== null, fn ($query) => $query->whereIn('branch_id', $branches))
                ->selectRaw('COUNT(*) AS count, COALESCE(SUM(amount_due), 0) AS amount')
                ->toBase()->first();
            $payables = PurchaseInvoice::query()
                ->where('status', 'posted')
                ->where('amount_due', '>', 0)
                ->where('due_date', '<=', $today->addDays(7)->toDateString())
                ->when($branches !== null, fn ($query) => $query->whereIn('branch_id', $branches))
                ->selectRaw('COUNT(*) AS count, COALESCE(SUM(amount_due), 0) AS amount')
                ->toBase()->first();

            return [
                'cash' => Money::sum(array_map(fn (int $id): Money => $balances[$id] ?? Money::zero(), $cashAccounts)),
                'cash_accounts' => count($cashAccounts),
                'cash_branches' => $branches === null ? Branch::query()->count() : count($branches),
                'sales' => $this->sales($start, $end, $branches),
                'sales_previous' => $this->sales($start->subMonthNoOverflow()->startOfMonth(), $start->subDay(), $branches),
                'profit' => $income->netIncome(),
                'revenue' => $income->revenue->total,
                'receivable_due' => Money::of((string) $receivables->amount),
                'receivable_due_count' => (int) $receivables->count,
                'payable_due' => Money::of((string) $payables->amount),
                'payable_due_count' => (int) $payables->count,
            ];
        });
    }

    /**
     * Penjualan 12 bulan sampai bulan terpilih.
     *
     * @return array<string, Money> YYYY-MM → penjualan bersih
     */
    public function monthlySales(User $user, ?int $branchId, CarbonImmutable $month): array
    {
        return $this->remember('monthly-sales', [$user->id, $branchId, $month->format('Y-m')], function () use ($user, $branchId, $month): array {
            $branches = $this->branchScope($user, $branchId);
            $start = $month->startOfMonth()->subMonthsNoOverflow(11);
            $end = $month->endOfMonth();
            $result = [];

            for ($cursor = $start; $cursor->lessThanOrEqualTo($end); $cursor = $cursor->addMonthNoOverflow()) {
                $result[$cursor->format('Y-m')] = Money::zero();
            }

            foreach ($this->salesByMonth($start, $end, $branches) as $key => $amount) {
                $result[$key] = $amount;
            }

            return $result;
        });
    }

    /**
     * Pendapatan (pendapatan + pendapatan lain) vs beban (HPP + beban + beban lain) 12 bulan.
     *
     * @return array<string, array{income: Money, expense: Money}>
     */
    public function incomeVsExpense(User $user, ?int $branchId, CarbonImmutable $month): array
    {
        return $this->remember('income-expense', [$user->id, $branchId, $month->format('Y-m')], function () use ($user, $branchId, $month): array {
            $branches = $this->branchScope($user, $branchId);
            $start = $month->startOfMonth()->subMonthsNoOverflow(11);
            $end = $month->endOfMonth();
            $result = [];

            for ($cursor = $start; $cursor->lessThanOrEqualTo($end); $cursor = $cursor->addMonthNoOverflow()) {
                $result[$cursor->format('Y-m')] = ['income' => Money::zero(), 'expense' => Money::zero()];
            }

            $incomeTypes = [AccountType::Revenue->value, AccountType::OtherIncome->value];
            $expenseTypes = [AccountType::Cogs->value, AccountType::Expense->value, AccountType::OtherExpense->value];

            $this->balances->withoutClosing($this->balances->lines($branches)
                ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
                ->whereIn('accounts.type', [...$incomeTypes, ...$expenseTypes])
                ->whereBetween('journal_lines.date', [$start->toDateString(), $end->toDateString()]))
                ->groupByRaw("to_char(journal_lines.date, 'YYYY-MM'), accounts.type")
                ->selectRaw("to_char(journal_lines.date, 'YYYY-MM') AS month, accounts.type, SUM(journal_lines.debit) - SUM(journal_lines.credit) AS balance")
                ->toBase()
                ->get()
                ->each(function (object $row) use (&$result, $incomeTypes): void {
                    $balance = Money::of((string) $row->balance);

                    if (in_array($row->type, $incomeTypes, true)) {
                        $result[$row->month]['income'] = $result[$row->month]['income']->minus($balance);
                    } else {
                        $result[$row->month]['expense'] = $result[$row->month]['expense']->plus($balance);
                    }
                });

            return $result;
        });
    }

    /**
     * Faktur penjualan yang jatuh tempo dari hari ini sampai 7 hari ke depan (maks. 5).
     *
     * @return list<array{id: int, customer: string, number: string, due_date: CarbonImmutable, amount_due: Money}>
     */
    public function dueInvoices(User $user, ?int $branchId, int $limit = 5): array
    {
        return $this->remember('due-invoices', [$user->id, $branchId, $limit, $this->today()->toDateString()], function () use ($user, $branchId, $limit): array {
            $branches = $this->branchScope($user, $branchId);
            $today = $this->today();

            return SalesInvoice::query()
                ->with('customer')
                ->where('status', 'posted')
                ->where('amount_due', '>', 0)
                ->whereBetween('due_date', [$today->toDateString(), $today->addDays(7)->toDateString()])
                ->when($branches !== null, fn ($query) => $query->whereIn('branch_id', $branches))
                ->orderBy('due_date')
                ->orderBy('id')
                ->limit($limit)
                ->get()
                ->map(fn (SalesInvoice $invoice): array => [
                    'id' => $invoice->id,
                    'customer' => (string) $invoice->customer?->name,
                    'number' => (string) $invoice->number,
                    'due_date' => CarbonImmutable::parse($invoice->due_date->toDateString()),
                    'amount_due' => $invoice->amount_due,
                ])
                ->all();
        });
    }

    /**
     * Saldo stok per gudang di bawah minimum (maks. 5), urut persentase kekurangan terbesar.
     *
     * @return list<array{product_id: int, product: string, warehouse: string, quantity: BigDecimal, minimum: BigDecimal, shortage: BigDecimal, unit: string}>
     */
    public function lowStock(User $user, ?int $branchId, int $limit = 5): array
    {
        return $this->remember('low-stock', [$user->id, $branchId, $limit], function () use ($user, $branchId, $limit): array {
            $branches = $this->branchScope($user, $branchId);

            return StockBalance::query()
                ->join('products', 'products.id', '=', 'stock_balances.product_id')
                ->join('warehouses', 'warehouses.id', '=', 'stock_balances.warehouse_id')
                ->join('branches', 'branches.id', '=', 'warehouses.branch_id')
                ->leftJoin('units', 'units.id', '=', 'products.base_unit_id')
                ->where('products.type', ProductType::Stock->value)
                ->where('products.is_active', true)
                ->whereNull('products.deleted_at')
                ->where('products.min_stock', '>', 0)
                ->whereColumn('stock_balances.qty', '<', 'products.min_stock')
                ->when($branches !== null, fn ($query) => $query->whereIn('warehouses.branch_id', $branches))
                ->orderByRaw('(products.min_stock - stock_balances.qty) / products.min_stock DESC')
                ->orderBy('products.sku')
                ->limit($limit)
                ->get(['stock_balances.product_id', 'products.sku', 'products.name', 'warehouses.name as warehouse', 'branches.name as branch', 'stock_balances.qty', 'products.min_stock', 'units.code as unit'])
                ->map(fn ($row): array => [
                    'product_id' => (int) $row->product_id,
                    'product' => "{$row->sku} · {$row->name}",
                    'warehouse' => "{$row->warehouse} · {$row->branch}",
                    'quantity' => BigDecimal::of((string) $row->qty),
                    'minimum' => BigDecimal::of((string) $row->min_stock),
                    'shortage' => BigDecimal::of((string) $row->min_stock)->minus((string) $row->qty),
                    'unit' => (string) $row->unit,
                ])
                ->all();
        });
    }

    /**
     * Dasbor Kasir (DESIGN 6.6): penjualan & transaksi hari ini di cabangnya, kas di laci, 10 transaksi terakhirnya.
     *
     * @return array{sales: Money, transactions: int, drawer: Money, recent: list<array{id: int, number: string, date: CarbonImmutable, customer: string, total: Money, status: string}>}
     */
    public function cashier(User $user): array
    {
        return $this->remember('cashier', [$user->id, $this->today()->toDateString()], function () use ($user): array {
            $branches = $this->branchScope($user, null);
            $today = $this->today();

            $drawerAccounts = CashBankAccount::query()->accessibleBy($user)->where('type', 'cash')->pluck('account_id')->map(fn ($id): int => (int) $id)->all();
            $balances = $this->balances->balancesAsOf($today, $branches);

            return [
                'sales' => $this->sales($today, $today, $branches),
                'transactions' => SalesInvoice::query()
                    ->where('status', 'posted')
                    ->where('kind', '!=', SalesInvoiceKind::Opening->value)
                    ->whereDate('date', $today->toDateString())
                    ->when($branches !== null, fn ($query) => $query->whereIn('branch_id', $branches))
                    ->count(),
                'drawer' => Money::sum(array_map(fn (int $id): Money => $balances[$id] ?? Money::zero(), $drawerAccounts)),
                'recent' => SalesInvoice::query()
                    ->with('customer')
                    ->where('created_by', $user->getKey())
                    ->where('kind', '!=', SalesInvoiceKind::Opening->value)
                    ->latest('id')
                    ->limit(10)
                    ->get()
                    ->map(fn (SalesInvoice $invoice): array => [
                        'id' => $invoice->id,
                        'number' => (string) ($invoice->number ?? __('sales.draft_number', ['id' => $invoice->id])),
                        'date' => CarbonImmutable::parse($invoice->date->toDateString()),
                        'customer' => (string) $invoice->customer?->name,
                        'total' => $invoice->total,
                        'status' => $invoice->status->label(),
                    ])
                    ->all(),
            ];
        });
    }

    public static function percentChange(Money $current, Money $previous): ?string
    {
        if ($previous->isZero()) {
            return null;
        }

        return (string) $current->minus($previous)->getAmount()->multipliedBy(100)->dividedBy($previous->getAmount()->abs(), 1, RoundingMode::HalfUp);
    }

    /**
     * @param  list<int>|null  $branches
     */
    private function sales(CarbonImmutable $from, CarbonImmutable $until, ?array $branches): Money
    {
        return Money::sum($this->salesByMonth($from, $until, $branches));
    }

    /**
     * @param  list<int>|null  $branches
     * @return array<string, Money>
     */
    private function salesByMonth(CarbonImmutable $from, CarbonImmutable $until, ?array $branches): array
    {
        $range = [$from->toDateString(), $until->toDateString()];
        $invoices = SalesInvoiceLine::query()
            ->join('sales_invoices as d', 'd.id', '=', 'sales_invoice_lines.sales_invoice_id')
            ->where('d.status', 'posted')
            ->where('d.kind', '!=', SalesInvoiceKind::Opening->value)
            ->whereBetween('d.date', $range)
            ->when($branches !== null, fn ($query) => $query->whereIn('d.branch_id', $branches))
            ->groupByRaw("to_char(d.date, 'YYYY-MM')")
            ->selectRaw("to_char(d.date, 'YYYY-MM') AS month, SUM(sales_invoice_lines.dpp) AS amount")
            ->toBase()->pluck('amount', 'month');
        $returns = SalesReturnLine::query()
            ->join('sales_returns as d', 'd.id', '=', 'sales_return_lines.sales_return_id')
            ->where('d.status', 'posted')
            ->whereBetween('d.date', $range)
            ->when($branches !== null, fn ($query) => $query->whereIn('d.branch_id', $branches))
            ->groupByRaw("to_char(d.date, 'YYYY-MM')")
            ->selectRaw("to_char(d.date, 'YYYY-MM') AS month, SUM(sales_return_lines.dpp) AS amount")
            ->toBase()->pluck('amount', 'month');

        $result = [];

        foreach ($invoices->keys()->merge($returns->keys())->unique() as $month) {
            $result[$month] = Money::of((string) ($invoices[$month] ?? '0'))->minus((string) ($returns[$month] ?? '0'));
        }

        return $result;
    }

    /**
     * @template T
     *
     * @param  list<mixed>  $parts
     * @param  \Closure(): T  $callback
     * @return T
     */
    private function remember(string $name, array $parts, \Closure $callback): mixed
    {
        return $this->cache->remember((int) $this->currentCompany->id(), $name, $parts, $callback);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Reporting\Services\DashboardService;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;
use App\Support\Formatting\Rupiah;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Dasbor Kasir (DESIGN 6.6): penjualan & jumlah transaksi hari ini di cabangnya, kas di laci.
 */
class CashierStats extends StatsOverviewWidget
{
    use ReadsDashboardFilters;

    protected static ?int $sort = 10;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ! $user->can(Permission::ReportFinancialView->value) && $user->can(Permission::ReportSalesDaily->value);
    }

    protected function getColumns(): int
    {
        return 3;
    }

    protected function getStats(): array
    {
        $data = app(DashboardService::class)->cashier($this->dashboardUser());

        return [
            Stat::make(__('reports.dashboard.cashier.sales_today'), Rupiah::display($data['sales']))->description(__('reports.dashboard.cards.sales_hint')),
            Stat::make(__('reports.dashboard.cashier.transactions_today'), (string) $data['transactions']),
            Stat::make(__('reports.dashboard.cashier.cash_drawer'), Rupiah::display($data['drawer'])),
        ];
    }
}

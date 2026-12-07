<?php

declare(strict_types=1);

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Reporting\Services\DashboardService;
use App\Domain\Tenancy\Enums\Permission;
use App\Filament\Pages\CashBank\CashBalances;
use App\Filament\Pages\Purchasing\PayableAging;
use App\Filament\Pages\Reports\IncomeStatement;
use App\Filament\Pages\Reports\SalesReportPage;
use App\Filament\Pages\Sales\ReceivableAging;
use App\Support\Formatting\Rupiah;
use App\Support\Formatting\TanggalIndonesia;
use App\Support\Money\Money;
use Brick\Math\RoundingMode;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Lima kartu ringkasan (DESIGN 6.2): nilai ringkas, nilai penuh di tooltip, klik ke laporan terkait.
 */
class SummaryStats extends StatsOverviewWidget
{
    use ReadsDashboardFilters;

    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return static::managerCan(Permission::ReportFinancialView);
    }

    protected function getColumns(): int
    {
        return 5;
    }

    protected function getStats(): array
    {
        $month = $this->month();
        $data = app(DashboardService::class)->summary($this->dashboardUser(), $this->branchId(), $month);
        $change = DashboardService::percentChange($data['sales'], $data['sales_previous']);
        $previous = TanggalIndonesia::monthName((int) $month->subMonthNoOverflow()->format('n'));
        $margin = $data['revenue']->isZero() ? null
            : (string) $data['profit']->getAmount()->multipliedBy(100)->dividedBy($data['revenue']->getAmount(), 1, RoundingMode::HalfUp);
        $range = ['filters' => ['from' => $month->startOfMonth()->toDateString(), 'until' => $month->endOfMonth()->toDateString(), 'branch_id' => $this->branchId()]];

        return [
            $this->stat('cash_bank', $data['cash'], __('reports.dashboard.cards.accounts', ['accounts' => $data['cash_accounts'], 'branches' => $data['cash_branches']]), 'gray', CashBalances::getUrl()),
            $this->stat('sales_month', $data['sales'],
                $change === null ? __('reports.dashboard.cards.sales_hint') : __('reports.dashboard.cards.change', ['percent' => ($change[0] === '-' ? '' : '+').str_replace('.', ',', $change), 'month' => $previous]),
                $change === null ? 'gray' : ($change[0] === '-' ? 'danger' : 'success'),
                SalesReportPage::getUrl()),
            $this->stat('profit_month', $data['profit'],
                $margin === null ? __('reports.dashboard.cards.profit_hint') : __('reports.dashboard.cards.margin', ['percent' => str_replace('.', ',', $margin)]),
                $data['profit']->isNegative() ? 'danger' : 'success',
                IncomeStatement::getUrl($range)),
            $this->stat('receivable_due', $data['receivable_due'], __('reports.dashboard.cards.overdue_count', ['count' => $data['receivable_due_count']]),
                $data['receivable_due_count'] > 0 ? 'danger' : 'gray', ReceivableAging::getUrl()),
            $this->stat('payable_due', $data['payable_due'], __('reports.dashboard.cards.payable_week', ['count' => $data['payable_due_count']]),
                $data['payable_due_count'] > 0 ? 'danger' : 'gray', PayableAging::getUrl()),
        ];
    }

    private function stat(string $key, Money $value, string $description, string $color, ?string $url): Stat
    {
        return Stat::make(__('reports.dashboard.cards.'.$key), Rupiah::compact($value))
            ->description($description)
            ->descriptionColor($color)
            ->url($url)
            ->extraAttributes(['title' => Rupiah::display($value)]);
    }
}

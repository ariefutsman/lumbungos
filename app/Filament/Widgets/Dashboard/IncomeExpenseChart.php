<?php

declare(strict_types=1);

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Reporting\Services\DashboardService;
use App\Domain\Tenancy\Enums\Permission;
use App\Support\Formatting\TanggalIndonesia;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;

/**
 * Pendapatan vs beban 12 bulan (PRD 12.3), dalam juta Rupiah.
 */
class IncomeExpenseChart extends ChartWidget
{
    use ReadsDashboardFilters;

    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '180px';

    public static function canView(): bool
    {
        return static::managerCan(Permission::ReportFinancialView);
    }

    public function getHeading(): string
    {
        return __('reports.dashboard.income_expense_chart');
    }

    public function getDescription(): string
    {
        return __('reports.dashboard.sales_chart_unit');
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $series = app(DashboardService::class)->incomeVsExpense($this->dashboardUser(), $this->branchId(), $this->month());
        $millions = fn (string $side): array => array_map(fn (array $row): float => (float) (string) $row[$side]->getAmount()->dividedBy(1000000, 1, RoundingMode::HalfUp), array_values($series));

        return [
            'datasets' => [
                ['label' => __('reports.dashboard.income'), 'data' => $millions('income'), 'borderColor' => '#0F3D3E', 'backgroundColor' => '#0F3D3E', 'tension' => 0.3],
                ['label' => __('reports.dashboard.expense'), 'data' => $millions('expense'), 'borderColor' => '#A33A12', 'backgroundColor' => '#A33A12', 'tension' => 0.3],
            ],
            'labels' => array_map(fn (string $key): string => TanggalIndonesia::monthShort((int) CarbonImmutable::parse($key.'-01')->format('n')), array_keys($series)),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'scales' => [
                'x' => ['grid' => ['display' => false]],
                'y' => ['grid' => ['color' => '#EEF2F0'], 'beginAtZero' => true],
            ],
        ];
    }
}

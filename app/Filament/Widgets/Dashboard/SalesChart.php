<?php

declare(strict_types=1);

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Reporting\Services\DashboardService;
use App\Domain\Tenancy\Enums\Permission;
use App\Support\Formatting\TanggalIndonesia;
use App\Support\Money\Money;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;

/**
 * Penjualan 12 bulan terakhir (DESIGN 6.3): batang bulan terpilih emas, lainnya hijau, dalam juta Rupiah.
 */
class SalesChart extends ChartWidget
{
    use ReadsDashboardFilters;

    protected static ?int $sort = 2;

    protected ?string $maxHeight = '220px';

    public static function canView(): bool
    {
        return static::managerCan(Permission::ReportSalesDaily);
    }

    public function getHeading(): string
    {
        return __('reports.dashboard.sales_chart');
    }

    public function getDescription(): string
    {
        return __('reports.dashboard.sales_chart_unit');
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $month = $this->month()->format('Y-m');
        $series = app(DashboardService::class)->monthlySales($this->dashboardUser(), $this->branchId(), $this->month());

        return [
            'datasets' => [[
                'label' => __('reports.dashboard.sales_chart_unit'),
                'data' => array_map(fn (Money $amount): float => (float) (string) $amount->getAmount()->dividedBy(1000000, 1, RoundingMode::HalfUp), array_values($series)),
                'backgroundColor' => array_map(fn (string $key): string => $key === $month ? '#E0A526' : '#0F3D3E', array_keys($series)),
                'borderRadius' => ['topLeft' => 6, 'topRight' => 6],
                'borderSkipped' => 'bottom',
            ]],
            'labels' => array_map(fn (string $key): string => TanggalIndonesia::monthShort((int) CarbonImmutable::parse($key.'-01')->format('n')), array_keys($series)),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['display' => false]],
            'scales' => [
                'x' => ['grid' => ['display' => false]],
                'y' => ['grid' => ['color' => '#EEF2F0'], 'beginAtZero' => true],
            ],
        ];
    }
}

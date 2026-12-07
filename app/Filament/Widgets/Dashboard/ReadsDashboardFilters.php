<?php

declare(strict_types=1);

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Reporting\Services\DashboardService;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Throwable;

/**
 * Filter cabang & bulan dari halaman Dasbor (disimpan di session, DESIGN 6.1).
 */
trait ReadsDashboardFilters
{
    use InteractsWithPageFilters;

    protected static bool $isLazy = true;

    protected function dashboardUser(): User
    {
        /** @var User */
        return auth()->user();
    }

    protected function branchId(): ?int
    {
        $value = $this->pageFilters['branch_id'] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    protected function month(): CarbonImmutable
    {
        $value = $this->pageFilters['month'] ?? null;

        try {
            return is_string($value) && preg_match('/^\d{4}-\d{2}$/', $value) === 1
                ? CarbonImmutable::parse($value.'-01')
                : app(DashboardService::class)->today()->startOfMonth();
        } catch (Throwable) {
            return app(DashboardService::class)->today()->startOfMonth();
        }
    }

    protected static function managerCan(Permission $permission): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can(Permission::ReportFinancialView->value) && $user->can($permission->value);
    }
}

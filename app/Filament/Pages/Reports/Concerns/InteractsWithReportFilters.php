<?php

declare(strict_types=1);

namespace App\Filament\Pages\Reports\Concerns;

use App\Domain\Tenancy\Enums\Permission;
use App\Filament\Support\BranchOptions;
use Carbon\CarbonImmutable;
use Livewire\WithPagination;
use Throwable;

/**
 * Filter laporan (tanggal & cabang) dan paginasi. Cabang dibatasi ke cabang yang boleh diakses user (PRD 5).
 */
trait InteractsWithReportFilters
{
    use WithPagination;

    /** @var array<string, mixed> */
    public array $filters = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::ReportFinancialView->value) ?? false;
    }

    public function updatedFilters(): void
    {
        $this->resetPage();
    }

    protected function filterDate(string $key, CarbonImmutable $default): CarbonImmutable
    {
        $value = $this->filters[$key] ?? null;

        if (! is_string($value) || $value === '') {
            return $default;
        }

        try {
            return CarbonImmutable::parse($value)->startOfDay();
        } catch (Throwable) {
            return $default;
        }
    }

    /**
     * @return list<int>|null
     */
    protected function branchScope(): ?array
    {
        return BranchOptions::scopeForReport($this->filters['branch_id'] ?? null);
    }

    protected function branchLabel(): string
    {
        $selected = $this->filters['branch_id'] ?? null;

        return filled($selected)
            ? (BranchOptions::forCurrentUser(activeOnly: false)[(int) $selected] ?? '')
            : __('accounting.reports.all_branches');
    }
}

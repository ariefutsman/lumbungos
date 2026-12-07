<?php

declare(strict_types=1);

namespace App\Filament\Pages\Reports;

use App\Domain\Period\Services\PeriodService;
use App\Domain\Reporting\Support\ReportFilters;
use App\Filament\Pages\Reports\Concerns\HasReportExports;
use App\Filament\Pages\Reports\Concerns\InteractsWithReportFilters;
use App\Filament\Support\BranchOptions;
use App\Filament\Support\InventoryOptions;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;

/**
 * Dasar halaman laporan Fase 11: filter di atas, isi dari kelas laporan (sama dengan PDF/Excel).
 *
 * @property-read Schema $form
 */
abstract class ReportPage extends Page
{
    use HasReportExports;
    use InteractsWithReportFilters;

    protected string $view = 'filament.pages.reports.document';

    protected static ?int $navigationSort = 30;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(static::reportClass())->authorize($user);
    }

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.reports');
    }

    public static function getNavigationLabel(): string
    {
        return app(static::reportClass())->title();
    }

    public function getTitle(): string
    {
        return app(static::reportClass())->title();
    }

    /**
     * @return array<string, mixed>
     */
    abstract protected function defaultFilters(): array;

    public function mount(): void
    {
        $this->form->fill($this->defaultFilters());
    }

    protected function today(): CarbonImmutable
    {
        return app(PeriodService::class)->today();
    }

    protected static function dateField(string $name, string $label): DatePicker
    {
        return DatePicker::make($name)->label($label)->native(false)->displayFormat('d/m/Y')->live();
    }

    /**
     * @return list<DatePicker>
     */
    protected static function rangeFields(): array
    {
        return [
            static::dateField('from', __('accounting.reports.filters.from')),
            static::dateField('until', __('accounting.reports.filters.until')),
        ];
    }

    protected static function branchField(): Select
    {
        return Select::make('branch_id')
            ->label(__('accounting.reports.filters.branch'))
            ->options(fn (): array => BranchOptions::forCurrentUser(activeOnly: false))
            ->placeholder(__('accounting.reports.all_branches'))
            ->live()
            ->native(false);
    }

    protected static function warehouseField(): Select
    {
        return Select::make('warehouse_id')
            ->label(__('reports.filters.warehouse'))
            ->options(fn (): array => InventoryOptions::warehouses(activeOnly: false))
            ->placeholder(__('reports.all_warehouses'))
            ->live()
            ->native(false);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        /** @var User $user */
        $user = auth()->user();

        return [
            'document' => app(static::reportClass())->document(ReportFilters::of($this->filters), $user),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Pages\Reports;

use App\Domain\Accounting\Services\LedgerService;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Reporting\Reports\TrialBalanceReport;
use App\Filament\Pages\Reports\Concerns\HasReportExports;
use App\Filament\Pages\Reports\Concerns\InteractsWithReportFilters;
use App\Filament\Support\BranchOptions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Schema;

/**
 * Neraca saldo (PRD 12.1): saldo semua akun per tanggal; total debit = total kredit.
 *
 * @property-read Schema $form
 */
class TrialBalance extends Page
{
    use HasReportExports;
    use InteractsWithReportFilters;

    protected static ?string $slug = 'laporan/neraca-saldo';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.pages.reports.trial-balance';

    public static function reportClass(): string
    {
        return TrialBalanceReport::class;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.reports');
    }

    public static function getNavigationLabel(): string
    {
        return __('accounting.reports.trial_balance');
    }

    public function getTitle(): string
    {
        return __('accounting.reports.trial_balance');
    }

    public function mount(): void
    {
        $this->form->fill([
            'as_of' => app(PeriodService::class)->today()->toDateString(),
            'branch_id' => null,
            'include_zero' => false,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('filters')
            ->columns(3)
            ->components([
                DatePicker::make('as_of')
                    ->label(__('accounting.reports.filters.as_of'))
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->live(),
                Select::make('branch_id')
                    ->label(__('accounting.reports.filters.branch'))
                    ->options(fn (): array => BranchOptions::forCurrentUser(activeOnly: false))
                    ->placeholder(__('accounting.reports.all_branches'))
                    ->live()
                    ->native(false),
                Toggle::make('include_zero')
                    ->label(__('accounting.reports.filters.include_zero'))
                    ->inline(false)
                    ->live(),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $asOf = $this->filterDate('as_of', app(PeriodService::class)->today());

        return [
            'asOf' => $asOf,
            'branchLabel' => $this->branchLabel(),
            'report' => app(LedgerService::class)->trialBalance($asOf, $this->branchScope(), (bool) ($this->filters['include_zero'] ?? false)),
        ];
    }
}

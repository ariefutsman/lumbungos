<?php

declare(strict_types=1);

namespace App\Filament\Pages\Reports;

use App\Domain\Accounting\Services\LedgerService;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Reporting\Reports\GeneralJournalReport;
use App\Filament\Pages\Reports\Concerns\HasReportExports;
use App\Filament\Pages\Reports\Concerns\InteractsWithReportFilters;
use App\Filament\Support\BranchOptions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;

/**
 * Laporan Jurnal Umum (PRD 12.1): semua jurnal per tanggal dengan baris debit/kredit.
 *
 * @property-read Schema $form
 */
class GeneralJournal extends Page
{
    use HasReportExports;
    use InteractsWithReportFilters;

    protected static ?string $slug = 'laporan/jurnal-umum';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.pages.reports.general-journal';

    public static function reportClass(): string
    {
        return GeneralJournalReport::class;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.reports');
    }

    public static function getNavigationLabel(): string
    {
        return __('accounting.reports.general_journal');
    }

    public function getTitle(): string
    {
        return __('accounting.reports.general_journal');
    }

    public function mount(): void
    {
        $today = app(PeriodService::class)->today();

        $this->form->fill([
            'from' => $today->startOfMonth()->toDateString(),
            'until' => $today->toDateString(),
            'branch_id' => null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('filters')
            ->columns(3)
            ->components([
                DatePicker::make('from')->label(__('accounting.reports.filters.from'))->native(false)->displayFormat('d/m/Y')->live(),
                DatePicker::make('until')->label(__('accounting.reports.filters.until'))->native(false)->displayFormat('d/m/Y')->live(),
                Select::make('branch_id')
                    ->label(__('accounting.reports.filters.branch'))
                    ->options(fn (): array => BranchOptions::forCurrentUser(activeOnly: false))
                    ->placeholder(__('accounting.reports.all_branches'))
                    ->live()
                    ->native(false),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $today = app(PeriodService::class)->today();
        $from = $this->filterDate('from', $today->startOfMonth());
        $until = $this->filterDate('until', $today);
        $ledger = app(LedgerService::class);
        $branches = $this->branchScope();

        return [
            'from' => $from,
            'until' => $until,
            'branchLabel' => $this->branchLabel(),
            'journals' => $ledger->journals($from, $until, $branches, 25, $this->getPage()),
            'totals' => $ledger->totals($from, $until, $branches),
        ];
    }
}

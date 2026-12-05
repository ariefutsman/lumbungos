<?php

declare(strict_types=1);

namespace App\Filament\Resources\FiscalYears\Pages;

use App\Domain\Accounting\Models\Journal;
use App\Domain\Period\Actions\ChangeFiscalYearStartMonthAction;
use App\Domain\Period\Actions\CreateFiscalYearAction;
use App\Domain\Period\Models\FiscalYear;
use App\Domain\Period\Services\PeriodService;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\FiscalYears\FiscalYearResource;
use App\Support\Formatting\TanggalIndonesia;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListFiscalYears extends ListRecords
{
    use HandlesDomainExceptions;

    protected static string $resource = FiscalYearResource::class;

    protected function getHeaderActions(): array
    {
        $canCreate = fn (): bool => auth()->user()?->can('create', FiscalYear::class) ?? false;

        return [
            ActionGroup::make([
                Action::make('createPrevious')
                    ->label(__('accounting.fiscal_year.create_previous'))
                    ->icon(Heroicon::OutlinedChevronDoubleLeft)
                    ->requiresConfirmation()
                    ->modalHeading(__('accounting.fiscal_year.create_previous_heading'))
                    ->modalDescription(__('accounting.fiscal_year.create_description'))
                    ->visible($canCreate)
                    ->action(fn () => $this->createFiscalYear(CreateFiscalYearAction::PREVIOUS)),
                Action::make('changeStartMonth')
                    ->label(__('accounting.fiscal_year.change_start'))
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->modalDescription(__('accounting.fiscal_year.change_start_description'))
                    ->visible(fn (): bool => $canCreate() && ! Journal::query()->exists())
                    ->fillForm(fn (): array => ['month' => app(PeriodService::class)->startMonth()])
                    ->schema([
                        Select::make('month')
                            ->label(__('accounting.fiscal_year.fields.start_month'))
                            ->options(collect(range(1, 12))->mapWithKeys(fn (int $month): array => [$month => TanggalIndonesia::monthName($month)])->all())
                            ->required()
                            ->native(false),
                    ])
                    ->action(function (array $data): void {
                        $year = $this->runDomainAction(fn () => app(ChangeFiscalYearStartMonthAction::class)->execute((int) $data['month']));

                        Notification::make()->success()->title(__('accounting.fiscal_year.start_changed', ['name' => $year->name]))->send();
                    }),
            ])->button()->color('gray')->label(__('filament-actions::group.trigger.label')),
            Action::make('createNext')
                ->label(__('accounting.fiscal_year.create_next'))
                ->requiresConfirmation()
                ->modalHeading(__('accounting.fiscal_year.create_next_heading'))
                ->modalDescription(__('accounting.fiscal_year.create_description'))
                ->visible($canCreate)
                ->action(fn () => $this->createFiscalYear(CreateFiscalYearAction::NEXT)),
        ];
    }

    private function createFiscalYear(string $direction): void
    {
        $year = $this->runDomainAction(fn () => app(CreateFiscalYearAction::class)->execute($direction));

        Notification::make()->success()->title(__('accounting.fiscal_year.created', ['name' => $year->name]))->send();
    }
}

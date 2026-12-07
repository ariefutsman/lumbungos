<?php

declare(strict_types=1);

namespace App\Filament\Pages\Accounting;

use App\Domain\Period\Actions\CloseFiscalYearAction;
use App\Domain\Period\Actions\ClosePeriodAction;
use App\Domain\Period\Actions\CreatePphFinalUmkmJournalAction;
use App\Domain\Period\Actions\ReopenFiscalYearAction;
use App\Domain\Period\Actions\ReopenPeriodAction;
use App\Domain\Period\Actions\UpdateClosingSettingsAction;
use App\Domain\Period\DTOs\PeriodChecklist;
use App\Domain\Period\DTOs\YearClosingPreview;
use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Period\Models\FiscalYear;
use App\Domain\Period\Models\Period;
use App\Domain\Period\Services\ClosingSettings;
use App\Domain\Period\Services\PeriodChecklistService;
use App\Domain\Period\Services\YearClosingService;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Domain\Tenancy\Enums\Permission;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\Journals\JournalResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Collection;

/**
 * Tutup buku (PRD 11.2–11.3, D-097 s.d. D-099): checklist & tutup bulan berurutan, jurnal PPh Final UMKM (draft),
 * tutup tahun dengan pratinjau jurnal penutup, serta buka kembali periode/tahun (Owner, alasan wajib).
 */
class ClosingPage extends Page
{
    use HandlesDomainExceptions;

    protected static ?string $slug = 'tutup-buku';

    protected static ?int $navigationSort = 50;

    protected string $view = 'filament.pages.accounting.closing';

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::PeriodCloseMonth->value) ?? false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.accounting');
    }

    public static function getNavigationLabel(): string
    {
        return __('period.page.title');
    }

    public function getTitle(): string
    {
        return __('period.page.title');
    }

    public function getSubheading(): ?string
    {
        return __('period.page.subheading');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $next = $this->nextPeriod();

        return [
            'next' => $next,
            'checklist' => $next === null ? null : app(PeriodChecklistService::class)->check($next),
            'years' => $this->years(),
            'closedPeriods' => Period::query()
                ->with(['closer', 'fiscalYear'])
                ->where('status', PeriodStatus::Closed->value)
                ->withCount('balances')
                ->orderByDesc('starts_on')
                ->limit(24)
                ->get(),
            'previews' => $this->previews(),
        ];
    }

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            $this->closePeriodAction(),
            $this->pphAction(),
            Action::make('settings')
                ->label(__('period.actions.settings'))
                ->icon('heroicon-o-cog-6-tooth')
                ->color('gray')
                ->visible(fn (): bool => $this->user()->can(Permission::PeriodCloseYear->value))
                ->fillForm(fn (): array => ['close_drawing' => app(ClosingSettings::class)->closeDrawingToCapital()])
                ->schema([
                    Toggle::make('close_drawing')
                        ->label(__('period.actions.close_drawing'))
                        ->helperText(__('period.actions.close_drawing_help')),
                ])
                ->action(function (array $data): void {
                    $this->runOrHalt(fn () => app(UpdateClosingSettingsAction::class)->execute($this->user(), (bool) ($data['close_drawing'] ?? false)));

                    Notification::make()->success()->title(__('period.actions.settings_saved'))->send();
                }),
        ];
    }

    public function closePeriodAction(): Action
    {
        return Action::make('closePeriod')
            ->label(fn (): string => __('period.actions.close_period', ['period' => $this->nextPeriod()?->label() ?? '']))
            ->icon('heroicon-o-lock-closed')
            ->visible(fn (): bool => ($period = $this->nextPeriod()) !== null && $this->user()->can('close', $period))
            ->disabled(fn (): bool => ! ($this->checklist()?->canClose() ?? false))
            ->requiresConfirmation()
            ->modalHeading(fn (): string => __('period.actions.close_period_heading', ['period' => $this->nextPeriod()?->label() ?? '']))
            ->modalDescription(__('period.actions.close_period_help'))
            ->action(function (): void {
                $period = $this->nextPeriod();

                if ($period === null) {
                    return;
                }

                $closed = $this->runOrHalt(fn () => app(ClosePeriodAction::class)->execute($this->user(), $period));

                Notification::make()->success()->title(__('period.actions.closed', ['period' => $closed->label()]))->send();
            });
    }

    public function pphAction(): Action
    {
        return Action::make('pph')
            ->label(__('period.actions.pph'))
            ->icon('heroicon-o-receipt-percent')
            ->color('gray')
            ->visible(fn (): bool => $this->nextPeriod() !== null
                && $this->user()->can(Permission::JournalCreate->value)
                && app(TaxSettingsService::class)->get()->pphFinalUmkmEnabled)
            ->requiresConfirmation()
            ->modalHeading(fn (): string => __('period.actions.pph_heading', ['period' => $this->nextPeriod()?->label() ?? '']))
            ->modalDescription(__('period.actions.pph_help'))
            ->action(function (): void {
                $period = $this->nextPeriod();

                if ($period === null) {
                    return;
                }

                $journal = $this->runOrHalt(fn () => app(CreatePphFinalUmkmJournalAction::class)->execute($this->user(), $period));

                Notification::make()
                    ->success()
                    ->title(__('period.actions.pph_created', ['period' => $period->label()]))
                    ->actions([
                        Action::make('view')
                            ->label(__('period.actions.view_journal'))
                            ->url(JournalResource::getUrl('view', ['record' => $journal])),
                    ])
                    ->send();
            });
    }

    public function closeYearAction(): Action
    {
        return Action::make('closeYear')
            ->label(fn (array $arguments): string => __('period.actions.close_year', ['year' => $this->yearFromArguments($arguments)?->name ?? '']))
            ->icon('heroicon-o-archive-box')
            ->size('sm')
            ->visible(fn (array $arguments): bool => ($year = $this->yearFromArguments($arguments)) !== null && $this->user()->can('close', $year))
            ->requiresConfirmation()
            ->modalWidth('3xl')
            ->modalHeading(fn (array $arguments): string => __('period.actions.close_year_heading', ['year' => $this->yearFromArguments($arguments)?->name ?? '']))
            ->modalDescription(fn (array $arguments): string => __('period.actions.close_year_help', ['date' => $this->yearFromArguments($arguments)?->ends_on->format('d/m/Y') ?? '']))
            ->modalContent(fn (array $arguments) => view('filament.pages.accounting.year-closing-preview', [
                'preview' => ($year = $this->yearFromArguments($arguments)) === null ? null : app(YearClosingService::class)->preview($year),
            ]))
            ->action(function (array $arguments): void {
                $year = $this->yearFromArguments($arguments);

                if ($year === null) {
                    return;
                }

                $closed = $this->runOrHalt(fn () => app(CloseFiscalYearAction::class)->execute($this->user(), $year));

                Notification::make()->success()->title(__('period.actions.year_closed', ['year' => $closed->name]))->send();
            });
    }

    public function reopenYearAction(): Action
    {
        return Action::make('reopenYear')
            ->label(__('period.actions.reopen_year'))
            ->icon('heroicon-o-lock-open')
            ->color('danger')
            ->size('sm')
            ->link()
            ->visible(fn (array $arguments): bool => ($year = $this->yearFromArguments($arguments)) !== null && $this->user()->can('reopen', $year))
            ->modalHeading(fn (array $arguments): string => __('period.actions.reopen_year_heading', ['year' => $this->yearFromArguments($arguments)?->name ?? '']))
            ->modalDescription(__('period.actions.reopen_year_help'))
            ->schema([
                Textarea::make('reason')->label(__('period.actions.reason'))->required()->maxLength(500),
            ])
            ->action(function (array $arguments, array $data): void {
                $year = $this->yearFromArguments($arguments);

                if ($year === null) {
                    return;
                }

                $reopened = $this->runOrHalt(fn () => app(ReopenFiscalYearAction::class)->execute($this->user(), $year, (string) ($data['reason'] ?? '')));

                Notification::make()->success()->title(__('period.actions.year_reopened', ['year' => $reopened->name]))->send();
            });
    }

    public function reopenPeriodAction(): Action
    {
        return Action::make('reopenPeriod')
            ->label(__('period.actions.reopen_period'))
            ->icon('heroicon-o-lock-open')
            ->color('danger')
            ->size('sm')
            ->link()
            ->visible(fn (array $arguments): bool => ($period = $this->periodFromArguments($arguments)) !== null
                && $this->user()->can('reopen', $period)
                && ! $period->fiscalYear->isClosed())
            ->modalHeading(fn (array $arguments): string => __('period.actions.reopen_period_heading', ['period' => $this->periodFromArguments($arguments)?->label() ?? '']))
            ->modalDescription(function (array $arguments): string {
                $period = $this->periodFromArguments($arguments);
                $later = $period === null ? collect() : app(PeriodChecklistService::class)->closedAfter($period);

                return $later->isEmpty()
                    ? __('period.actions.reopen_period_help_single')
                    : __('period.actions.reopen_period_help', ['periods' => $later->map(fn (Period $item): string => $item->label())->implode(', ')]);
            })
            ->schema([
                Textarea::make('reason')->label(__('period.actions.reason'))->required()->maxLength(500),
            ])
            ->action(function (array $arguments, array $data): void {
                $period = $this->periodFromArguments($arguments);

                if ($period === null) {
                    return;
                }

                $reopened = $this->runOrHalt(fn () => app(ReopenPeriodAction::class)->execute($this->user(), $period, (string) ($data['reason'] ?? '')));

                Notification::make()->success()->title(__('period.actions.reopened', ['count' => $reopened->count()]))->send();
            });
    }

    public function journalUrl(?int $journalId): ?string
    {
        return $journalId === null ? null : JournalResource::getUrl('view', ['record' => $journalId]);
    }

    private function nextPeriod(): ?Period
    {
        return app(PeriodChecklistService::class)->nextToClose();
    }

    private function checklist(): ?PeriodChecklist
    {
        $period = $this->nextPeriod();

        return $period === null ? null : app(PeriodChecklistService::class)->check($period);
    }

    /**
     * @return Collection<int, FiscalYear>
     */
    private function years(): Collection
    {
        return FiscalYear::query()
            ->with(['closer', 'reopener', 'closingJournal'])
            ->withCount(['periods', 'periods as closed_periods_count' => fn ($query) => $query->where('status', PeriodStatus::Closed->value)])
            ->orderByDesc('starts_on')
            ->get();
    }

    /**
     * Pratinjau laba bersih untuk tahun buku terbuka yang 12 periodenya sudah ditutup.
     *
     * @return array<int, YearClosingPreview>
     */
    private function previews(): array
    {
        return FiscalYear::query()
            ->where('status', PeriodStatus::Open->value)
            ->whereDoesntHave('periods', fn ($query) => $query->where('status', PeriodStatus::Open->value))
            ->get()
            ->mapWithKeys(fn (FiscalYear $year): array => [$year->id => app(YearClosingService::class)->preview($year)])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function yearFromArguments(array $arguments): ?FiscalYear
    {
        $id = $arguments['year'] ?? null;

        return is_numeric($id) ? FiscalYear::query()->find((int) $id) : null;
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function periodFromArguments(array $arguments): ?Period
    {
        $id = $arguments['period'] ?? null;

        return is_numeric($id) ? Period::query()->with('fiscalYear')->find((int) $id) : null;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     *
     * @throws Halt
     */
    private function runOrHalt(callable $callback): mixed
    {
        return $this->runDomainAction($callback);
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}

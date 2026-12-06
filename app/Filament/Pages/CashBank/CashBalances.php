<?php

declare(strict_types=1);

namespace App\Filament\Pages\CashBank;

use App\Domain\CashBank\Services\CashBalanceService;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Tenancy\Enums\Permission;
use App\Filament\Pages\Reports\GeneralLedger;
use App\Filament\Support\BranchOptions;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Throwable;

/**
 * Saldo kas & bank real-time per rekening dan cabang (PRD 7.4), dibaca dari buku besar.
 *
 * @property-read Schema $form
 */
class CashBalances extends Page
{
    protected static ?string $slug = 'saldo-kas';

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.cash-bank.cash-balances';

    /** @var array<string, mixed> */
    public array $filters = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::CashView->value) ?? false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.cash_bank');
    }

    public static function getNavigationLabel(): string
    {
        return __('cash.balance.title');
    }

    public function getTitle(): string
    {
        return __('cash.balance.title');
    }

    public function mount(): void
    {
        $this->form->fill([
            'as_of' => app(PeriodService::class)->today()->toDateString(),
            'branch_id' => null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('filters')
            ->columns(4)
            ->components([
                DatePicker::make('as_of')->label(__('cash.balance.as_of'))->native(false)->displayFormat('d/m/Y')->live(),
                Select::make('branch_id')
                    ->label(__('sales.fields.branch'))
                    ->options(fn (): array => BranchOptions::forCurrentUser(activeOnly: false))
                    ->placeholder(__('cash.balance.all_branches'))
                    ->live()
                    ->native(false),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        /** @var User $user */
        $user = auth()->user();
        $asOf = $this->asOf();
        $branchId = filled($this->filters['branch_id'] ?? null) ? (int) $this->filters['branch_id'] : null;

        return [
            'asOf' => $asOf,
            'help' => __('cash.balance.help'),
            ...app(CashBalanceService::class)->balances($user, $asOf, $branchId),
        ];
    }

    public function ledgerUrl(int $accountId, ?int $branchId): ?string
    {
        return GeneralLedger::canAccess()
            ? GeneralLedger::getUrl(array_filter(['account' => $accountId, 'branch' => $branchId, 'until' => $this->asOf()->toDateString()]))
            : null;
    }

    private function asOf(): CarbonImmutable
    {
        $value = $this->filters['as_of'] ?? null;

        try {
            return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->startOfDay() : app(PeriodService::class)->today();
        } catch (Throwable) {
            return app(PeriodService::class)->today();
        }
    }
}

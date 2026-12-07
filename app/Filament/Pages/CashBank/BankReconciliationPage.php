<?php

declare(strict_types=1);

namespace App\Filament\Pages\CashBank;

use App\Domain\CashBank\Actions\SaveBankReconciliationAction;
use App\Domain\CashBank\DTOs\ReconciliationReport;
use App\Domain\CashBank\Models\BankReconciliation;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\CashBank\Services\ReconciliationService;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Tenancy\Enums\Permission;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\BankStatementLines\BankStatementLineResource;
use App\Filament\Support\BankOptions;
use App\Filament\Support\MoneyInput;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Rekonsiliasi bank (PRD 10.2, D-096): saldo bank vs saldo buku, item hanya di bank / hanya di buku, dan selisih.
 * Disimpan hanya bila selisih nol.
 *
 * @property-read Schema $form
 */
class BankReconciliationPage extends Page
{
    use HandlesDomainExceptions;

    protected static ?string $slug = 'rekonsiliasi-bank';

    protected static ?int $navigationSort = 55;

    protected string $view = 'filament.pages.cash-bank.bank-reconciliation';

    /** @var array<string, mixed> */
    public array $filters = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::BankReconcile->value) ?? false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.cash_bank');
    }

    public static function getNavigationLabel(): string
    {
        return __('bank.reconciliation.title');
    }

    public function getTitle(): string
    {
        return __('bank.reconciliation.title');
    }

    public function mount(): void
    {
        $this->form->fill([
            'cash_bank_account_id' => array_key_first(BankOptions::bankAccounts()),
            'date' => app(PeriodService::class)->today()->toDateString(),
            'bank_balance' => null,
            'notes' => null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('filters')
            ->columns(4)
            ->components([
                Select::make('cash_bank_account_id')->label(__('bank.fields.account'))->options(fn (): array => BankOptions::bankAccounts())->live()->native(false),
                DatePicker::make('date')->label(__('bank.reconciliation.date'))->native(false)->displayFormat('d/m/Y')->live(),
                MoneyInput::make('bank_balance')
                    ->label(__('bank.reconciliation.bank_balance_manual'))
                    ->helperText(__('bank.reconciliation.bank_balance_manual_help'))
                    ->live(onBlur: true),
                TextInput::make('notes')->label(__('bank.fields.notes'))->maxLength(500),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $cashBank = $this->cashBank();
        $date = $this->date();

        return [
            'report' => $cashBank === null ? null : app(ReconciliationService::class)->report($cashBank, $date, $this->manualBalance()),
            'history' => $this->history($cashBank),
            'linesUrl' => BankStatementLineResource::getUrl('index'),
        ];
    }

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')
                ->label(__('bank.reconciliation.save'))
                ->icon('heroicon-o-check-badge')
                ->requiresConfirmation()
                ->modalDescription(__('bank.reconciliation.save_help'))
                ->disabled(fn (): bool => ! ($this->report()?->isBalanced() ?? false))
                ->action(function (): void {
                    try {
                        $this->runDomainAction(fn () => app(SaveBankReconciliationAction::class)->execute(
                            $this->user(),
                            (int) $this->filters['cash_bank_account_id'],
                            $this->date()->toDateString(),
                            $this->manualBalance(),
                            $this->filters['notes'] ?? null,
                        ));
                    } catch (Halt) {
                        return;
                    }

                    Notification::make()->success()->title(__('bank.reconciliation.saved'))->send();
                }),
        ];
    }

    private function report(): ?ReconciliationReport
    {
        $cashBank = $this->cashBank();

        return $cashBank === null ? null : app(ReconciliationService::class)->report($cashBank, $this->date(), $this->manualBalance());
    }

    /**
     * @return Collection<int, BankReconciliation>
     */
    private function history(?CashBankAccount $cashBank): Collection
    {
        return $cashBank === null ? collect() : BankReconciliation::query()
            ->where('cash_bank_account_id', $cashBank->id)
            ->with('creator')
            ->latest('date')
            ->limit(12)
            ->get();
    }

    private function cashBank(): ?CashBankAccount
    {
        $id = $this->filters['cash_bank_account_id'] ?? null;

        return blank($id) ? null : CashBankAccount::query()->accessibleBy($this->user())->with('account')->find((int) $id);
    }

    private function manualBalance(): ?string
    {
        $value = $this->filters['bank_balance'] ?? null;

        return is_string($value) && preg_match('/^-?\d{1,18}(\.\d{1,2})?$/', trim($value)) === 1 ? trim($value) : null;
    }

    private function date(): CarbonImmutable
    {
        $value = $this->filters['date'] ?? null;

        try {
            return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->startOfDay() : app(PeriodService::class)->today();
        } catch (Throwable) {
            return app(PeriodService::class)->today();
        }
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}

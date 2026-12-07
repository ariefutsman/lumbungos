<?php

declare(strict_types=1);

namespace App\Filament\Pages\Accounting;

use App\Domain\Accounting\Actions\UpdateAccountMappingsAction;
use App\Domain\Accounting\Enums\AccountMappingKey as Key;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Services\AccountMappingService;
use App\Domain\Tenancy\Enums\Permission;
use App\Filament\Concerns\HandlesDomainExceptions;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;

/**
 * Akun default (PRD 6.3): Owner & Akuntan.
 *
 * @property-read Schema $form
 */
class AccountMappings extends Page
{
    use HandlesDomainExceptions;

    protected static ?string $slug = 'akun-default';

    protected static ?int $navigationSort = 30;

    protected string $view = 'filament.pages.form-page';

    /** @var array<string, mixed> */
    public array $data = [];

    /**
     * @var array<string, list<Key>>
     */
    private const GROUPS = [
        'sales' => [Key::SalesRevenue, Key::SalesReturn, Key::SalesDiscount, Key::AccountsReceivable, Key::CustomerDeposit],
        'purchasing' => [Key::AccountsPayable, Key::SupplierDeposit, Key::PurchaseExpense],
        'inventory' => [Key::Inventory, Key::Cogs, Key::InventoryAdjustment],
        'tax' => [Key::VatIn, Key::VatOut, Key::Pph21Payable, Key::Pph23Payable, Key::Pph42Payable, Key::PphFinalUmkmPayable, Key::PrepaidTaxPph23, Key::TaxExpense],
        'equity' => [Key::RetainedEarnings, Key::CurrentYearEarnings, Key::OpeningBalanceEquity, Key::OwnerCapital, Key::OwnerDrawing],
        'other' => [Key::BankCharges],
    ];

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::CoaManage->value) ?? false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.accounting');
    }

    public static function getNavigationLabel(): string
    {
        return __('accounting.mappings.title');
    }

    public function getTitle(): string
    {
        return __('accounting.mappings.title');
    }

    public function getSubheading(): ?string
    {
        return __('accounting.mappings.subheading');
    }

    public function mount(): void
    {
        $this->form->fill(app(AccountMappingService::class)->all());
    }

    public function form(Schema $schema): Schema
    {
        $accounts = Account::query()
            ->postable()
            ->orderByRaw('code COLLATE "C"')
            ->get();

        $sections = [];

        foreach (self::GROUPS as $group => $keys) {
            $sections[] = Section::make(__('accounting.mappings.groups.'.$group))
                ->columns(2)
                ->columnSpanFull()
                ->schema(array_map(fn (Key $key): Select => Select::make($key->value)
                    ->label($key->label())
                    ->options($accounts
                        ->filter(fn (Account $account): bool => in_array($account->type, $key->allowedTypes(), true))
                        ->mapWithKeys(fn (Account $account): array => [$account->id => $account->label()])
                        ->all())
                    ->searchable()
                    ->required(), $keys));
        }

        return $schema->components($sections)->statePath('data');
    }

    public function save(): void
    {
        try {
            $this->runDomainAction(fn () => app(UpdateAccountMappingsAction::class)->execute($this->form->getState()));
        } catch (Halt) {
            return;
        }

        Notification::make()->success()->title(__('accounting.mappings.saved'))->send();
    }

    /**
     * @return list<Action>
     */
    public function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label(__('filament-panels::resources/pages/edit-record.form.actions.save.label'))
                ->submit('save')
                ->keyBindings(['mod+s']),
        ];
    }
}

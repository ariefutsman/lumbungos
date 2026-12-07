<?php

declare(strict_types=1);

namespace App\Filament\Pages\Tax;

use App\Domain\Accounting\Enums\AccountType;
use App\Domain\Accounting\Models\Account;
use App\Domain\Tax\Actions\UpdateTaxSettingsAction;
use App\Domain\Tax\DTOs\TaxRounding;
use App\Domain\Tax\Enums\TaxRoundingMode;
use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Domain\Tenancy\Enums\Permission;
use App\Filament\Concerns\HandlesDomainExceptions;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;

/**
 * Pengaturan pajak perusahaan (PRD 9.1): Owner & Akuntan.
 *
 * @property-read Schema $form
 */
class TaxSettings extends Page
{
    use HandlesDomainExceptions;

    protected static ?string $slug = 'pengaturan-pajak';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.pages.form-page';

    /** @var array<string, mixed> */
    public array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::TaxManage->value) ?? false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.tax');
    }

    public static function getNavigationLabel(): string
    {
        return __('tax.settings.title');
    }

    public function getTitle(): string
    {
        return __('tax.settings.title');
    }

    public function getSubheading(): ?string
    {
        return __('tax.settings.subheading');
    }

    public function mount(): void
    {
        $settings = app(TaxSettingsService::class)->get();

        $this->form->fill([
            'is_pkp' => $settings->isPkp,
            'prices_include_vat' => $settings->pricesIncludeVat,
            'pph_final_umkm_enabled' => $settings->pphFinalUmkmEnabled,
            'pph_final_umkm_revenue_account_ids' => app(TaxSettingsService::class)->pphFinalUmkmRevenueAccountIds(),
            'default_vat_rate_id' => $settings->defaultVatRateId,
            'rounding_mode' => $settings->rounding->mode->value,
            'rounding_precision' => $settings->rounding->precision,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('tax.settings.sections.status'))
                    ->description(__('tax.verify_note'))
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('is_pkp')
                            ->label(__('tax.settings.fields.is_pkp'))
                            ->helperText(__('tax.settings.help.is_pkp'))
                            ->live(),
                        Select::make('default_vat_rate_id')
                            ->label(__('tax.settings.fields.default_vat_rate'))
                            ->helperText(__('tax.settings.help.default_vat_rate'))
                            ->options(fn (): array => TaxRate::query()
                                ->ofType(TaxType::Vat)
                                ->where('is_active', true)
                                ->orderBy('code')
                                ->get()
                                ->mapWithKeys(fn (TaxRate $rate): array => [$rate->id => $rate->label()])
                                ->all())
                            ->required(fn (Get $get): bool => (bool) $get('is_pkp'))
                            ->native(false),
                        Toggle::make('prices_include_vat')
                            ->label(__('tax.settings.fields.prices_include_vat'))
                            ->helperText(__('tax.settings.help.prices_include_vat')),
                        Toggle::make('pph_final_umkm_enabled')
                            ->label(__('tax.settings.fields.pph_final_umkm_enabled'))
                            ->helperText(__('tax.settings.help.pph_final_umkm_enabled'))
                            ->live(),
                        Select::make('pph_final_umkm_revenue_account_ids')
                            ->label(__('tax.settings.fields.pph_final_umkm_revenue_accounts'))
                            ->helperText(__('tax.settings.help.pph_final_umkm_revenue_accounts'))
                            ->multiple()
                            ->options(fn (): array => Account::query()
                                ->where('type', AccountType::Revenue->value)
                                ->where('is_header', false)
                                ->orderBy('code')
                                ->get()
                                ->mapWithKeys(fn (Account $account): array => [$account->id => $account->label()])
                                ->all())
                            ->required(fn (Get $get): bool => (bool) $get('pph_final_umkm_enabled'))
                            ->visible(fn (Get $get): bool => (bool) $get('pph_final_umkm_enabled'))
                            ->native(false),
                    ]),
                Section::make(__('tax.settings.sections.rounding'))
                    ->description(__('tax.settings.help.rounding'))
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('rounding_mode')
                            ->label(__('tax.settings.fields.rounding_mode'))
                            ->options(TaxRoundingMode::options())
                            ->required()
                            ->native(false),
                        Select::make('rounding_precision')
                            ->label(__('tax.settings.fields.rounding_precision'))
                            ->options(collect(TaxRounding::PRECISIONS)->mapWithKeys(fn (int $precision): array => [$precision => __('tax.rounding_precision.'.$precision)])->all())
                            ->required()
                            ->native(false),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        try {
            $this->runDomainAction(fn () => app(UpdateTaxSettingsAction::class)->execute($this->form->getState()));
        } catch (Halt) {
            return;
        }

        Notification::make()->success()->title(__('tax.settings.saved'))->send();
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

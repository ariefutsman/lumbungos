<?php

declare(strict_types=1);

namespace App\Filament\Pages\Sales;

use App\Domain\Sales\Actions\UpdateSalesSettingsAction;
use App\Domain\Sales\Services\SalesSettingsService;
use App\Domain\Tenancy\Enums\Permission;
use App\Filament\Concerns\HandlesDomainExceptions;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;

/**
 * Pengaturan penjualan (D-063): Owner & Admin (`company.update`).
 *
 * @property-read Schema $form
 */
class SalesSettings extends Page
{
    use HandlesDomainExceptions;

    protected static ?string $slug = 'pengaturan-penjualan';

    protected static ?int $navigationSort = 95;

    protected string $view = 'filament.pages.form-page';

    /** @var array<string, mixed> */
    public array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::CompanyUpdate->value) ?? false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.sales');
    }

    public static function getNavigationLabel(): string
    {
        return __('sales.settings.title');
    }

    public function getTitle(): string
    {
        return __('sales.settings.title');
    }

    public function mount(): void
    {
        $this->form->fill([
            'block_over_credit_limit' => app(SalesSettingsService::class)->blocksOverCreditLimit(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('block_over_credit_limit')
                            ->label(__('sales.settings.block_over_credit_limit'))
                            ->helperText(__('sales.settings.block_over_credit_limit_help')),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        try {
            $this->runDomainAction(fn () => app(UpdateSalesSettingsAction::class)->execute($this->form->getState()));
        } catch (Halt) {
            return;
        }

        Notification::make()->success()->title(__('sales.settings.saved'))->send();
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

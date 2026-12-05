<?php

declare(strict_types=1);

namespace App\Filament\Pages\Inventory;

use App\Domain\Inventory\Actions\UpdateInventorySettingsAction;
use App\Domain\Inventory\Services\InventorySettingsService;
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
 * Pengaturan persediaan (PRD 7.6): Owner & Admin (`company.update`).
 *
 * @property-read Schema $form
 */
class InventorySettings extends Page
{
    use HandlesDomainExceptions;

    protected static ?string $slug = 'pengaturan-persediaan';

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.form-page';

    /** @var array<string, mixed> */
    public array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::CompanyUpdate->value) ?? false;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.inventory');
    }

    public static function getNavigationLabel(): string
    {
        return __('inventory.settings.title');
    }

    public function getTitle(): string
    {
        return __('inventory.settings.title');
    }

    public function mount(): void
    {
        $this->form->fill([
            'allow_negative_stock' => app(InventorySettingsService::class)->allowsNegativeStock(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('allow_negative_stock')
                            ->label(__('inventory.settings.allow_negative_stock'))
                            ->helperText(__('inventory.settings.allow_negative_stock_help')),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        try {
            $this->runDomainAction(fn () => app(UpdateInventorySettingsAction::class)->execute($this->form->getState()));
        } catch (Halt) {
            return;
        }

        Notification::make()->success()->title(__('inventory.settings.saved'))->send();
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

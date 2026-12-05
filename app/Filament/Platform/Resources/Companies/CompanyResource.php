<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\Companies;

use App\Domain\Tenancy\Actions\RecordSubscriptionAction;
use App\Domain\Tenancy\Actions\SetCompanyActiveAction;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Services\SubscriptionStatusService;
use App\Filament\Platform\Resources\Companies\Pages\ListCompanies;
use App\Filament\Support\MoneyInput;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use InvalidArgumentException;

/**
 * Super Admin: daftar perusahaan, status aktif, dan pencatatan langganan.
 */
class CompanyResource extends Resource
{
    protected static ?string $model = Company::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('app.company.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('app.company.plural');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label(__('app.company.fields.name'))
                    ->description(fn (Company $record): string => $record->slug)
                    ->weight('semibold')
                    ->searchable(['name', 'slug']),
                TextColumn::make('plan')
                    ->label(__('app.company.fields.plan'))
                    ->state(fn (Company $record): ?string => app(SubscriptionStatusService::class)->latest($record)?->plan->name),
                TextColumn::make('subscription_ends_on')
                    ->label(__('app.company.fields.subscription_ends_on'))
                    ->state(fn (Company $record): ?string => app(SubscriptionStatusService::class)->latest($record)?->ends_on->format('d/m/Y')),
                TextColumn::make('subscription_status')
                    ->label(__('app.company.fields.subscription_status'))
                    ->badge()
                    ->state(function (Company $record): string {
                        $current = app(SubscriptionStatusService::class)->current($record);

                        return $current?->status->label() ?? __('app.subscription_status.expired');
                    })
                    ->color(fn (Company $record): string => app(SubscriptionStatusService::class)->hasActiveSubscription($record) ? 'success' : 'danger'),
                IconColumn::make('is_active')
                    ->label(__('app.company.fields.is_active'))
                    ->boolean(),
                TextColumn::make('created_at')
                    ->label(__('app.company.fields.created_at'))
                    ->date('d/m/Y')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label(__('app.company.fields.is_active')),
            ])
            ->recordActions([
                Action::make('recordSubscription')
                    ->label(__('app.subscription.record'))
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->schema([
                        Select::make('plan_id')
                            ->label(__('app.subscription.fields.plan'))
                            ->options(fn (): array => Plan::query()->where('is_active', true)->orderBy('sort_order')->pluck('name', 'id')->all())
                            ->required()
                            ->native(false),
                        DatePicker::make('starts_on')
                            ->label(__('app.subscription.fields.starts_on'))
                            ->helperText(__('app.subscription.starts_on_help'))
                            ->displayFormat('d/m/Y'),
                        DatePicker::make('ends_on')
                            ->label(__('app.subscription.fields.ends_on'))
                            ->helperText(__('app.subscription.ends_on_help'))
                            ->displayFormat('d/m/Y'),
                        MoneyInput::make('price')
                            ->label(__('app.subscription.fields.price')),
                        DateTimePicker::make('paid_at')
                            ->label(__('app.subscription.fields.paid_at')),
                        TextInput::make('payment_reference')
                            ->label(__('app.subscription.fields.payment_reference'))
                            ->maxLength(150),
                        Textarea::make('notes')
                            ->label(__('app.subscription.fields.notes'))
                            ->rows(2),
                    ])
                    ->action(function (Company $record, array $data, Action $action): void {
                        /** @var User $actor */
                        $actor = auth()->user();

                        try {
                            app(RecordSubscriptionAction::class)->execute($actor, $record, $data);
                        } catch (InvalidArgumentException $exception) {
                            Notification::make()->danger()->title($exception->getMessage())->send();
                            $action->halt();
                        }

                        Notification::make()->success()->title(__('app.subscription.recorded'))->send();
                    }),
                Action::make('suspend')
                    ->label(__('app.actions.suspend'))
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->visible(fn (Company $record): bool => $record->is_active)
                    ->requiresConfirmation()
                    ->modalHeading(__('app.actions.suspend_confirm'))
                    ->schema([
                        Textarea::make('reason')
                            ->label(__('app.company.fields.suspended_reason'))
                            ->required()
                            ->rows(3),
                    ])
                    ->action(function (Company $record, array $data): void {
                        /** @var User $actor */
                        $actor = auth()->user();
                        app(SetCompanyActiveAction::class)->execute($actor, $record, false, $data['reason']);
                        Notification::make()->success()->title(__('app.actions.suspended'))->send();
                    }),
                Action::make('activate')
                    ->label(__('app.actions.activate'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(fn (Company $record): bool => ! $record->is_active)
                    ->requiresConfirmation()
                    ->modalHeading(__('app.actions.activate_confirm'))
                    ->action(function (Company $record): void {
                        /** @var User $actor */
                        $actor = auth()->user();
                        app(SetCompanyActiveAction::class)->execute($actor, $record, true);
                        Notification::make()->success()->title(__('app.actions.activated'))->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompanies::route('/'),
        ];
    }
}

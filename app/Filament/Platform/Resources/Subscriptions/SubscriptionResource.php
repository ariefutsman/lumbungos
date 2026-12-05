<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\Subscriptions;

use App\Domain\Tenancy\Enums\SubscriptionStatus;
use App\Domain\Tenancy\Models\Subscription;
use App\Filament\Platform\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Riwayat langganan semua perusahaan (baca saja; pencatatan lewat aksi di daftar Perusahaan).
 */
class SubscriptionResource extends Resource
{
    protected static ?string $model = Subscription::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('app.subscription.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('app.subscription.plural');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['company', 'plan']))
            ->defaultSort('ends_on', 'desc')
            ->columns([
                TextColumn::make('company.name')
                    ->label(__('app.subscription.fields.company'))
                    ->weight('semibold')
                    ->searchable(),
                TextColumn::make('plan.name')
                    ->label(__('app.subscription.fields.plan')),
                TextColumn::make('status')
                    ->label(__('app.subscription.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (SubscriptionStatus $state): string => $state->label()),
                TextColumn::make('starts_on')
                    ->label(__('app.subscription.fields.starts_on'))
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('ends_on')
                    ->label(__('app.subscription.fields.ends_on'))
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('price')
                    ->label(__('app.subscription.fields.price'))
                    ->formatStateUsing(fn (Money $state): string => Rupiah::display($state))
                    ->alignEnd(),
                TextColumn::make('payment_reference')
                    ->label(__('app.subscription.fields.payment_reference'))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('app.subscription.fields.status'))
                    ->options(SubscriptionStatus::options()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSubscriptions::route('/'),
        ];
    }
}

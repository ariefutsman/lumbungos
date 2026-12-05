<?php

declare(strict_types=1);

namespace App\Filament\Resources\TaxRates\Tables;

use App\Domain\Tax\Actions\DeleteTaxRateAction;
use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Filament\Support\DomainAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class TaxRatesTable
{
    public static function configure(Table $table): Table
    {
        $defaultVatRateId = fn (): ?int => app(TaxSettingsService::class)->get()->defaultVatRateId;

        return $table
            ->defaultSort('code')
            ->modifyQueryUsing(fn ($query) => $query->with('account'))
            ->description(__('tax.verify_note'))
            ->columns([
                TextColumn::make('code')
                    ->label(__('tax.rate.fields.code'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (TaxRate $record): ?string => $record->id === $defaultVatRateId() ? __('tax.rate.default_badge') : null),
                TextColumn::make('name')
                    ->label(__('tax.rate.fields.name'))
                    ->searchable(),
                TextColumn::make('type')
                    ->label(__('tax.rate.fields.type'))
                    ->formatStateUsing(fn (TaxType $state): string => $state->label())
                    ->badge()
                    ->color('gray'),
                TextColumn::make('rate')
                    ->label(__('tax.rate.fields.rate'))
                    ->formatStateUsing(fn (TaxRate $record): string => $record->rateLabel())
                    ->alignEnd(),
                TextColumn::make('dpp_multiplier_numerator')
                    ->label(__('tax.rate.fields.multiplier'))
                    ->formatStateUsing(fn (TaxRate $record): string => $record->multiplierLabel())
                    ->alignEnd(),
                TextColumn::make('effective_rate')
                    ->label(__('tax.rate.fields.effective_rate'))
                    ->state(fn (TaxRate $record): string => $record->effectiveRateLabel())
                    ->alignEnd(),
                TextColumn::make('account.code')
                    ->label(__('tax.rate.fields.account'))
                    ->placeholder(__('master.default_account'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('valid_from')
                    ->label(__('tax.rate.fields.valid_from'))
                    ->date('d/m/Y')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('valid_until')
                    ->label(__('tax.rate.fields.valid_until'))
                    ->date('d/m/Y')
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')
                    ->label(__('tax.rate.fields.is_active'))
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(__('tax.rate.fields.type'))
                    ->options(TaxType::options()),
                TernaryFilter::make('is_active')
                    ->label(__('tax.rate.fields.is_active')),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->using(fn (TaxRate $record): bool => DomainAction::run(function () use ($record): bool {
                        app(DeleteTaxRateAction::class)->execute($record);

                        return true;
                    })),
            ]);
    }
}

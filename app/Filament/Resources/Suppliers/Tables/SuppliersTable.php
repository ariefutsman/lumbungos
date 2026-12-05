<?php

declare(strict_types=1);

namespace App\Filament\Resources\Suppliers\Tables;

use App\Domain\Purchasing\Actions\DeleteSupplierAction;
use App\Domain\Purchasing\Models\Supplier;
use App\Filament\Support\DomainAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class SuppliersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')
                    ->label(__('master.supplier.fields.code'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label(__('master.supplier.fields.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('contact_person')
                    ->label(__('master.supplier.fields.contact_person'))
                    ->toggleable(),
                TextColumn::make('phone')
                    ->label(__('master.supplier.fields.phone'))
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('payment_term_days')
                    ->label(__('master.supplier.fields.payment_term_days'))
                    ->formatStateUsing(fn (int $state): string => __('master.days', ['count' => $state]))
                    ->toggleable(),
                IconColumn::make('is_pkp')
                    ->label(__('master.supplier.fields.is_pkp'))
                    ->boolean()
                    ->falseIcon('')
                    ->alignCenter()
                    ->toggleable(),
                IconColumn::make('is_active')
                    ->label(__('master.supplier.fields.is_active'))
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label(__('master.supplier.fields.is_active')),
                TernaryFilter::make('is_pkp')->label(__('master.supplier.fields.is_pkp')),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->using(fn (Supplier $record): bool => DomainAction::run(function () use ($record): bool {
                        app(DeleteSupplierAction::class)->execute($record);

                        return true;
                    })),
            ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\Customers\Tables;

use App\Domain\Sales\Actions\DeleteCustomerAction;
use App\Domain\Sales\Models\Customer;
use App\Filament\Support\DomainAction;
use App\Filament\Support\MoneyColumn;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class CustomersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')
                    ->label(__('master.customer.fields.code'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label(__('master.customer.fields.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('phone')
                    ->label(__('master.customer.fields.phone'))
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('payment_term_days')
                    ->label(__('master.customer.fields.payment_term_days'))
                    ->formatStateUsing(fn (int $state): string => __('master.days', ['count' => $state]))
                    ->toggleable(),
                MoneyColumn::make('credit_limit')
                    ->label(__('master.customer.fields.credit_limit'))
                    ->placeholder(__('master.unlimited'))
                    ->toggleable(),
                IconColumn::make('is_pkp')
                    ->label(__('master.customer.fields.is_pkp'))
                    ->boolean()
                    ->falseIcon('')
                    ->alignCenter()
                    ->toggleable(),
                IconColumn::make('is_active')
                    ->label(__('master.customer.fields.is_active'))
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label(__('master.customer.fields.is_active')),
                TernaryFilter::make('is_pkp')->label(__('master.customer.fields.is_pkp')),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->using(fn (Customer $record): bool => DomainAction::run(function () use ($record): bool {
                        app(DeleteCustomerAction::class)->execute($record);

                        return true;
                    })),
            ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\Warehouses\Tables;

use App\Filament\Resources\Warehouses\Schemas\WarehouseForm;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class WarehousesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('branch'))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')
                    ->label(__('app.warehouse.fields.code'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label(__('app.warehouse.fields.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('branch.name')
                    ->label(__('app.warehouse.fields.branch')),
                IconColumn::make('is_active')
                    ->label(__('app.warehouse.fields.is_active'))
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('branch_id')
                    ->label(__('app.warehouse.fields.branch'))
                    ->options(fn (): array => WarehouseForm::branchOptions()),
                TernaryFilter::make('is_active')
                    ->label(__('app.warehouse.fields.is_active')),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}

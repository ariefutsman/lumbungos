<?php

declare(strict_types=1);

namespace App\Filament\Resources\Branches\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class BranchesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('warehouses'))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')
                    ->label(__('app.branch.fields.code'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label(__('app.branch.fields.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('phone')
                    ->label(__('app.branch.fields.phone'))
                    ->toggleable(),
                TextColumn::make('warehouses_count')
                    ->label(__('app.branch.fields.warehouses_count'))
                    ->alignEnd(),
                IconColumn::make('is_active')
                    ->label(__('app.branch.fields.is_active'))
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label(__('app.branch.fields.is_active')),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}

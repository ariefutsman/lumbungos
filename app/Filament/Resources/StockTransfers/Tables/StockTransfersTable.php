<?php

declare(strict_types=1);

namespace App\Filament\Resources\StockTransfers\Tables;

use App\Domain\Inventory\Enums\StockDocumentStatus;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StockTransfersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['warehouse', 'toWarehouse'])->withCount('lines'))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('date')->orderByDesc('id'))
            ->columns([
                TextColumn::make('date')
                    ->label(__('inventory.fields.date'))
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('number')
                    ->label(__('inventory.fields.number'))
                    ->placeholder(__('inventory.status.draft'))
                    ->searchable(),
                TextColumn::make('warehouse.name')
                    ->label(__('inventory.fields.from_warehouse')),
                TextColumn::make('toWarehouse.name')
                    ->label(__('inventory.fields.to_warehouse')),
                TextColumn::make('lines_count')
                    ->label(__('inventory.fields.lines_count'))
                    ->alignEnd(),
                TextColumn::make('status')
                    ->label(__('inventory.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (StockDocumentStatus $state): string => $state->label())
                    ->color(fn (StockDocumentStatus $state): string => $state->color()),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('inventory.fields.status'))
                    ->options(StockDocumentStatus::options()),
            ])
            ->emptyStateHeading(__('inventory.transfer.empty'))
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}

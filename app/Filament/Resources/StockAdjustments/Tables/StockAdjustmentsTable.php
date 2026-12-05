<?php

declare(strict_types=1);

namespace App\Filament\Resources\StockAdjustments\Tables;

use App\Domain\Inventory\Enums\StockAdjustmentKind;
use App\Domain\Inventory\Enums\StockDocumentStatus;
use App\Filament\Support\InventoryOptions;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StockAdjustmentsTable
{
    public static function configure(Table $table, StockAdjustmentKind $kind): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('warehouse')->withCount('lines'))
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
                    ->label(__('inventory.fields.warehouse')),
                TextColumn::make('lines_count')
                    ->label(__('inventory.fields.lines_count'))
                    ->alignEnd(),
                TextColumn::make('notes')
                    ->label(__('inventory.fields.notes'))
                    ->limit(60)
                    ->placeholder('–')
                    ->wrap(),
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
                SelectFilter::make('warehouse_id')
                    ->label(__('inventory.fields.warehouse'))
                    ->options(fn (): array => InventoryOptions::warehouses(activeOnly: false)),
            ])
            ->emptyStateHeading(__('inventory.'.$kind->value.'.empty'))
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\PurchaseReturns\Tables;

use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Filament\Support\MoneyColumn;
use App\Filament\Support\PurchaseOptions;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PurchaseReturnsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['supplier', 'invoice']))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('date')->orderByDesc('id'))
            ->columns([
                TextColumn::make('date')
                    ->label(__('sales.fields.date'))
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('number')
                    ->label(__('sales.fields.number'))
                    ->placeholder(__('sales.status.draft'))
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('number', 'ilike', "%{$search}%")),
                TextColumn::make('invoice.number')
                    ->label(__('sales.fields.source_invoice')),
                TextColumn::make('supplier.name')
                    ->label(__('purchasing.fields.supplier'))
                    ->wrap(),
                MoneyColumn::make('total')
                    ->label(__('sales.fields.total')),
                MoneyColumn::make('deposit_remaining')
                    ->label(__('purchasing.deposit.remaining')),
                TextColumn::make('status')
                    ->label(__('sales.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (SalesDocumentStatus $state): string => $state->label())
                    ->color(fn (SalesDocumentStatus $state): string => $state->color()),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('sales.fields.status'))
                    ->options(SalesDocumentStatus::options()),
                SelectFilter::make('supplier_id')
                    ->label(__('purchasing.fields.supplier'))
                    ->options(fn (): array => PurchaseOptions::suppliers(activeOnly: false))
                    ->searchable(),
            ])
            ->emptyStateHeading(__('purchasing.return.empty'))
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}

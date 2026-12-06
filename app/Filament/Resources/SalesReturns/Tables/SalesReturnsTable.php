<?php

declare(strict_types=1);

namespace App\Filament\Resources\SalesReturns\Tables;

use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Filament\Support\MoneyColumn;
use App\Filament\Support\SalesOptions;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SalesReturnsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'invoice']))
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
                TextColumn::make('customer.name')
                    ->label(__('sales.fields.customer'))
                    ->wrap(),
                MoneyColumn::make('total')
                    ->label(__('sales.fields.total')),
                MoneyColumn::make('deposit_remaining')
                    ->label(__('sales.deposit.remaining')),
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
                SelectFilter::make('customer_id')
                    ->label(__('sales.fields.customer'))
                    ->options(fn (): array => SalesOptions::customers(activeOnly: false))
                    ->searchable(),
            ])
            ->emptyStateHeading(__('sales.return.empty'))
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}

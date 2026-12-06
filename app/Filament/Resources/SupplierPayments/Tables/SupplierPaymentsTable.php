<?php

declare(strict_types=1);

namespace App\Filament\Resources\SupplierPayments\Tables;

use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Filament\Support\MoneyColumn;
use App\Filament\Support\PurchaseOptions;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SupplierPaymentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['supplier', 'cashBankAccount.account'])->withCount('allocations'))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('date')->orderByDesc('id'))
            ->columns([
                TextColumn::make('date')
                    ->label(__('sales.fields.date'))
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('number')
                    ->label(__('sales.fields.number'))
                    ->placeholder(__('sales.status.draft'))
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $inner) => $inner
                        ->where('number', 'ilike', "%{$search}%")
                        ->orWhere('reference', 'ilike', "%{$search}%"))),
                TextColumn::make('supplier.name')
                    ->label(__('purchasing.fields.supplier'))
                    ->wrap(),
                TextColumn::make('cashBankAccount.account.name')
                    ->label(__('sales.fields.cash_bank_account')),
                MoneyColumn::make('amount')
                    ->label(__('purchasing.fields.paid_amount')),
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
            ->emptyStateHeading(__('purchasing.payment.empty'))
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}

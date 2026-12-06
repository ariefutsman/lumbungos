<?php

declare(strict_types=1);

namespace App\Filament\Resources\Concerns;

use App\Domain\CashBank\Enums\CashTransactionType;
use App\Domain\CashBank\Models\CashTransaction;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Filament\Support\BranchOptions;
use App\Filament\Support\MoneyColumn;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Daftar kas masuk, kas keluar, atau transfer.
 */
final class CashTransactionsTable
{
    public static function configure(Table $table, CashTransactionType $type): Table
    {
        $transfer = $type === CashTransactionType::Transfer;

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['branch', 'toBranch', 'cashBankAccount.account', 'toCashBankAccount.account', 'customer', 'supplier']))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('date')->orderByDesc('id'))
            ->columns(array_values(array_filter([
                TextColumn::make('date')
                    ->label(__('sales.fields.date'))
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('number')
                    ->label(__('sales.fields.number'))
                    ->placeholder(__('sales.status.draft'))
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $inner) => $inner
                        ->where('number', 'ilike', "%{$search}%")
                        ->orWhere('reference', 'ilike', "%{$search}%")
                        ->orWhere('counterparty', 'ilike', "%{$search}%")
                        ->orWhere('notes', 'ilike', "%{$search}%"))),
                TextColumn::make('branch.code')
                    ->label(__($transfer ? 'cash.fields.from_branch' : 'sales.fields.branch')),
                TextColumn::make('cashBankAccount.account.name')
                    ->label(__($transfer ? 'cash.fields.from_account' : 'cash.fields.cash_bank_account')),
                $transfer ? TextColumn::make('toCashBankAccount.account.name')
                    ->label(__('cash.fields.to_account'))
                    ->description(fn (CashTransaction $record): ?string => $record->to_branch_id !== $record->branch_id ? $record->toBranch?->code : null) : null,
                $transfer ? null : TextColumn::make('counterparty')
                    ->label(__('cash.fields.counterparty'))
                    ->state(fn (CashTransaction $record): ?string => $record->counterpartyName())
                    ->placeholder('–')
                    ->wrap(),
                $transfer ? null : TextColumn::make('notes')
                    ->label(__('cash.fields.description'))
                    ->limit(50)
                    ->placeholder('–')
                    ->toggleable(),
                MoneyColumn::make('amount')
                    ->label(__('cash.fields.amount')),
                TextColumn::make('status')
                    ->label(__('sales.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (SalesDocumentStatus $state): string => $state->label())
                    ->color(fn (SalesDocumentStatus $state): string => $state->color()),
            ])))
            ->filters([
                SelectFilter::make('status')
                    ->label(__('sales.fields.status'))
                    ->options(SalesDocumentStatus::options()),
                SelectFilter::make('branch_id')
                    ->label(__('sales.fields.branch'))
                    ->options(fn (): array => BranchOptions::forCurrentUser(activeOnly: false)),
            ])
            ->emptyStateHeading(__('cash.'.$type->value.'.empty'))
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}

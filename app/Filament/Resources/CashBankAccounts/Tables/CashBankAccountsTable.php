<?php

declare(strict_types=1);

namespace App\Filament\Resources\CashBankAccounts\Tables;

use App\Domain\CashBank\Actions\DeleteCashBankAccountAction;
use App\Domain\CashBank\Enums\CashBankType;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Filament\Support\DomainAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CashBankAccountsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query
                ->with(['account', 'branch'])
                ->join('accounts', 'accounts.id', '=', 'cash_bank_accounts.account_id')
                ->select('cash_bank_accounts.*')
                ->orderByRaw('accounts.code COLLATE "C"'))
            ->columns([
                TextColumn::make('account.code')
                    ->label(__('master.cash_bank.fields.code'))
                    ->searchable(),
                TextColumn::make('account.name')
                    ->label(__('master.cash_bank.fields.name'))
                    ->searchable(),
                TextColumn::make('type')
                    ->label(__('master.cash_bank.fields.type'))
                    ->formatStateUsing(fn (CashBankType $state): string => $state->label())
                    ->badge()
                    ->color(fn (CashBankType $state): string => $state === CashBankType::Bank ? 'info' : 'gray'),
                TextColumn::make('bank_name')
                    ->label(__('master.cash_bank.fields.bank_name'))
                    ->toggleable(),
                TextColumn::make('account_number')
                    ->label(__('master.cash_bank.fields.account_number'))
                    ->toggleable(),
                TextColumn::make('branch.name')
                    ->label(__('master.cash_bank.fields.branch'))
                    ->placeholder(__('master.all_branches'))
                    ->toggleable(),
                IconColumn::make('account.is_active')
                    ->label(__('master.cash_bank.fields.is_active'))
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(__('master.cash_bank.fields.type'))
                    ->options(CashBankType::options()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->using(fn (CashBankAccount $record): bool => DomainAction::run(function () use ($record): bool {
                        app(DeleteCashBankAccountAction::class)->execute($record);

                        return true;
                    })),
            ]);
    }
}

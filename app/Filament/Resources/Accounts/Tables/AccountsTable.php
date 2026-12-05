<?php

declare(strict_types=1);

namespace App\Filament\Resources\Accounts\Tables;

use App\Domain\Accounting\Actions\DeleteAccountAction;
use App\Domain\Accounting\Enums\AccountType;
use App\Domain\Accounting\Models\Account;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AccountsTable
{
    /** @var array<int, int>|null */
    private static ?array $depths = null;

    public static function configure(Table $table): Table
    {
        self::$depths = null;

        return $table
            // Kode bertingkat (1, 1-1, 1-1100, 1-1101) tersusun sebagai pohon bila diurutkan per byte.
            ->modifyQueryUsing(fn (Builder $query) => $query->reorder()->orderByRaw('accounts.code COLLATE "C"'))
            ->paginated([25, 50, 100, 'all'])
            ->defaultPaginationPageOption(100)
            ->columns([
                TextColumn::make('code')
                    ->label(__('accounting.account.fields.code'))
                    ->searchable()
                    ->weight(fn (Account $record): ?string => $record->is_header ? 'bold' : null),
                TextColumn::make('name')
                    ->label(__('accounting.account.fields.name'))
                    ->searchable()
                    ->formatStateUsing(fn (Account $record, string $state): string => str_repeat("\u{2003}", self::depth($record)).$state)
                    ->weight(fn (Account $record): ?string => $record->is_header ? 'bold' : null),
                TextColumn::make('type')
                    ->label(__('accounting.account.fields.type'))
                    ->formatStateUsing(fn (AccountType $state): string => $state->label())
                    ->badge()
                    ->color('gray'),
                TextColumn::make('normal_balance')
                    ->label(__('accounting.account.fields.normal_balance'))
                    ->formatStateUsing(fn ($state): string => $state->label())
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('is_header')
                    ->label(__('accounting.account.fields.kind'))
                    ->formatStateUsing(fn (bool $state): string => $state ? __('accounting.account.header') : __('accounting.account.detail'))
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_cash_bank')
                    ->label(__('accounting.account.fields.is_cash_bank'))
                    ->boolean()
                    ->trueIcon('heroicon-o-banknotes')
                    ->falseIcon('')
                    ->alignCenter()
                    ->toggleable(),
                IconColumn::make('is_active')
                    ->label(__('accounting.account.fields.is_active'))
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(__('accounting.account.fields.type'))
                    ->options(AccountType::options()),
                TernaryFilter::make('is_active')
                    ->label(__('accounting.account.fields.is_active')),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->using(function (Account $record): bool {
                        app(DeleteAccountAction::class)->execute($record);

                        return true;
                    }),
            ]);
    }

    /**
     * Kedalaman akun di pohon untuk indentasi nama (dihitung sekali per request).
     */
    private static function depth(Account $account): int
    {
        if (self::$depths === null) {
            $parents = Account::query()->pluck('parent_id', 'id')->all();
            self::$depths = [];

            foreach (array_keys($parents) as $id) {
                $depth = 0;
                $cursor = $parents[$id];

                while ($cursor !== null && $depth < 10) {
                    $depth++;
                    $cursor = $parents[$cursor] ?? null;
                }

                self::$depths[$id] = $depth;
            }
        }

        return self::$depths[$account->id] ?? 0;
    }
}

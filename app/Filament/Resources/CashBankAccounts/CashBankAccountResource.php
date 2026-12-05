<?php

declare(strict_types=1);

namespace App\Filament\Resources\CashBankAccounts;

use App\Domain\CashBank\Models\CashBankAccount;
use App\Filament\Resources\CashBankAccounts\Pages\CreateCashBankAccount;
use App\Filament\Resources\CashBankAccounts\Pages\EditCashBankAccount;
use App\Filament\Resources\CashBankAccounts\Pages\ListCashBankAccounts;
use App\Filament\Resources\CashBankAccounts\Schemas\CashBankAccountForm;
use App\Filament\Resources\CashBankAccounts\Tables\CashBankAccountsTable;
use App\Models\User;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CashBankAccountResource extends Resource
{
    protected static ?string $model = CashBankAccount::class;

    protected static ?string $slug = 'rekening-kas-bank';

    protected static ?int $navigationSort = 90;

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.cash_bank');
    }

    public static function getModelLabel(): string
    {
        return __('master.cash_bank.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('master.cash_bank.plural');
    }

    public static function getRecordTitle(?Model $record): string
    {
        return $record instanceof CashBankAccount ? $record->account->name : '';
    }

    public static function form(Schema $schema): Schema
    {
        return CashBankAccountForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CashBankAccountsTable::configure($table);
    }

    /**
     * Rekening bersama (tanpa cabang) dan rekening cabang yang boleh diakses user.
     *
     * @return Builder<CashBankAccount>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User $user */
        $user = auth()->user();

        return parent::getEloquentQuery()->accessibleBy($user);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCashBankAccounts::route('/'),
            'create' => CreateCashBankAccount::route('/create'),
            'edit' => EditCashBankAccount::route('/{record}/edit'),
        ];
    }
}

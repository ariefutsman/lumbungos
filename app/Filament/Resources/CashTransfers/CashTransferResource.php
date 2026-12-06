<?php

declare(strict_types=1);

namespace App\Filament\Resources\CashTransfers;

use App\Domain\CashBank\Enums\CashTransactionType;
use App\Domain\CashBank\Models\CashTransfer;
use App\Filament\Resources\CashTransfers\Pages\CreateCashTransfer;
use App\Filament\Resources\CashTransfers\Pages\EditCashTransfer;
use App\Filament\Resources\CashTransfers\Pages\ListCashTransfers;
use App\Filament\Resources\CashTransfers\Pages\ViewCashTransfer;
use App\Filament\Resources\CashTransfers\Schemas\CashTransferForm;
use App\Filament\Resources\Concerns\CashTransactionInfolist;
use App\Filament\Resources\Concerns\CashTransactionsTable;
use App\Models\User;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Transfer kas/bank (TRF, PRD 7.4): baris `cash_transactions` bertipe `transfer`.
 */
class CashTransferResource extends Resource
{
    protected static ?string $model = CashTransfer::class;

    protected static ?string $slug = 'transfer-kas';

    protected static ?int $navigationSort = 30;

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.cash_bank');
    }

    public static function getModelLabel(): string
    {
        return __('cash.transfer.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('cash.transfer.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return CashTransferForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CashTransactionInfolist::configure($schema, CashTransactionType::Transfer);
    }

    public static function table(Table $table): Table
    {
        return CashTransactionsTable::configure($table, CashTransactionType::Transfer);
    }

    /**
     * @return Builder<CashTransfer>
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
            'index' => ListCashTransfers::route('/'),
            'create' => CreateCashTransfer::route('/create'),
            'view' => ViewCashTransfer::route('/{record}'),
            'edit' => EditCashTransfer::route('/{record}/edit'),
        ];
    }
}

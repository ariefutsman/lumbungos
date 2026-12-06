<?php

declare(strict_types=1);

namespace App\Filament\Resources\CashOuts;

use App\Domain\CashBank\Enums\CashTransactionType;
use App\Domain\CashBank\Models\CashOut;
use App\Filament\Resources\CashOuts\Pages\CreateCashOut;
use App\Filament\Resources\CashOuts\Pages\EditCashOut;
use App\Filament\Resources\CashOuts\Pages\ListCashOuts;
use App\Filament\Resources\CashOuts\Pages\ViewCashOut;
use App\Filament\Resources\Concerns\CashTransactionForm;
use App\Filament\Resources\Concerns\CashTransactionInfolist;
use App\Filament\Resources\Concerns\CashTransactionsTable;
use App\Models\User;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Kas keluar (CO, PRD 7.4): baris `cash_transactions` bertipe `out`.
 */
class CashOutResource extends Resource
{
    protected static ?string $model = CashOut::class;

    protected static ?string $slug = 'kas-keluar';

    protected static ?int $navigationSort = 20;

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.cash_bank');
    }

    public static function getModelLabel(): string
    {
        return __('cash.out.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('cash.out.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return CashTransactionForm::configure($schema, CashTransactionType::Out);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CashTransactionInfolist::configure($schema, CashTransactionType::Out);
    }

    public static function table(Table $table): Table
    {
        return CashTransactionsTable::configure($table, CashTransactionType::Out);
    }

    /**
     * @return Builder<CashOut>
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
            'index' => ListCashOuts::route('/'),
            'create' => CreateCashOut::route('/create'),
            'view' => ViewCashOut::route('/{record}'),
            'edit' => EditCashOut::route('/{record}/edit'),
        ];
    }
}

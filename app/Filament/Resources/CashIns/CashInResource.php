<?php

declare(strict_types=1);

namespace App\Filament\Resources\CashIns;

use App\Domain\CashBank\Enums\CashTransactionType;
use App\Domain\CashBank\Models\CashIn;
use App\Filament\Resources\CashIns\Pages\CreateCashIn;
use App\Filament\Resources\CashIns\Pages\EditCashIn;
use App\Filament\Resources\CashIns\Pages\ListCashIns;
use App\Filament\Resources\CashIns\Pages\ViewCashIn;
use App\Filament\Resources\Concerns\CashTransactionForm;
use App\Filament\Resources\Concerns\CashTransactionInfolist;
use App\Filament\Resources\Concerns\CashTransactionsTable;
use App\Models\User;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Kas masuk (CI, PRD 7.4): baris `cash_transactions` bertipe `in`.
 */
class CashInResource extends Resource
{
    protected static ?string $model = CashIn::class;

    protected static ?string $slug = 'kas-masuk';

    protected static ?int $navigationSort = 10;

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.cash_bank');
    }

    public static function getModelLabel(): string
    {
        return __('cash.in.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('cash.in.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return CashTransactionForm::configure($schema, CashTransactionType::In);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CashTransactionInfolist::configure($schema, CashTransactionType::In);
    }

    public static function table(Table $table): Table
    {
        return CashTransactionsTable::configure($table, CashTransactionType::In);
    }

    /**
     * @return Builder<CashIn>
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
            'index' => ListCashIns::route('/'),
            'create' => CreateCashIn::route('/create'),
            'view' => ViewCashIn::route('/{record}'),
            'edit' => EditCashIn::route('/{record}/edit'),
        ];
    }
}

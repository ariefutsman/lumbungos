<?php

declare(strict_types=1);

namespace App\Filament\Resources\StockOpnames;

use App\Domain\Inventory\Models\StockOpname;
use App\Filament\Resources\StockOpnames\Pages\CreateStockOpname;
use App\Filament\Resources\StockOpnames\Pages\EditStockOpname;
use App\Filament\Resources\StockOpnames\Pages\ListStockOpnames;
use App\Filament\Resources\StockOpnames\Pages\ViewStockOpname;
use App\Filament\Resources\StockOpnames\Schemas\StockOpnameForm;
use App\Filament\Resources\StockOpnames\Schemas\StockOpnameInfolist;
use App\Filament\Resources\StockOpnames\Tables\StockOpnamesTable;
use App\Models\User;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Stok opname (OP, PRD 7.6).
 */
class StockOpnameResource extends Resource
{
    protected static ?string $model = StockOpname::class;

    protected static ?string $slug = 'stok-opname';

    protected static ?int $navigationSort = 52;

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.inventory');
    }

    public static function getModelLabel(): string
    {
        return __('inventory.opname.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('inventory.opname.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return StockOpnameForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return StockOpnameInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StockOpnamesTable::configure($table);
    }

    /**
     * @return Builder<StockOpname>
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
            'index' => ListStockOpnames::route('/'),
            'create' => CreateStockOpname::route('/create'),
            'view' => ViewStockOpname::route('/{record}'),
            'edit' => EditStockOpname::route('/{record}/edit'),
        ];
    }
}

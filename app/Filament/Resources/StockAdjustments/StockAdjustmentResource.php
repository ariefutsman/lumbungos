<?php

declare(strict_types=1);

namespace App\Filament\Resources\StockAdjustments;

use App\Domain\Inventory\Enums\StockAdjustmentKind;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Filament\Resources\StockAdjustments\Pages\CreateStockAdjustment;
use App\Filament\Resources\StockAdjustments\Pages\EditStockAdjustment;
use App\Filament\Resources\StockAdjustments\Pages\ListStockAdjustments;
use App\Filament\Resources\StockAdjustments\Pages\ViewStockAdjustment;
use App\Filament\Resources\StockAdjustments\Schemas\StockAdjustmentForm;
use App\Filament\Resources\StockAdjustments\Schemas\StockAdjustmentInfolist;
use App\Filament\Resources\StockAdjustments\Tables\StockAdjustmentsTable;
use App\Models\User;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Penyesuaian stok (ADJ, PRD 7.6).
 */
class StockAdjustmentResource extends Resource
{
    protected static ?string $model = StockAdjustment::class;

    protected static ?string $slug = 'penyesuaian-stok';

    protected static ?int $navigationSort = 50;

    public static function kind(): StockAdjustmentKind
    {
        return StockAdjustmentKind::Adjustment;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.inventory');
    }

    public static function getModelLabel(): string
    {
        return __('inventory.'.static::kind()->value.'.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('inventory.'.static::kind()->value.'.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return StockAdjustmentForm::configure($schema, static::kind());
    }

    public static function infolist(Schema $schema): Schema
    {
        return StockAdjustmentInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StockAdjustmentsTable::configure($table, static::kind());
    }

    /**
     * @return Builder<StockAdjustment>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User $user */
        $user = auth()->user();

        return parent::getEloquentQuery()->ofKind(static::kind())->accessibleBy($user);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockAdjustments::route('/'),
            'create' => CreateStockAdjustment::route('/create'),
            'view' => ViewStockAdjustment::route('/{record}'),
            'edit' => EditStockAdjustment::route('/{record}/edit'),
        ];
    }
}

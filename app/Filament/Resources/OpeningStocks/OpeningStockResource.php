<?php

declare(strict_types=1);

namespace App\Filament\Resources\OpeningStocks;

use App\Domain\Inventory\Enums\StockAdjustmentKind;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Filament\Resources\OpeningStocks\Pages\CreateOpeningStock;
use App\Filament\Resources\OpeningStocks\Pages\EditOpeningStock;
use App\Filament\Resources\OpeningStocks\Pages\ListOpeningStocks;
use App\Filament\Resources\OpeningStocks\Pages\ViewOpeningStock;
use App\Filament\Resources\StockAdjustments\StockAdjustmentResource;

/**
 * Saldo awal stok per gudang (PRD 7.8, D-044): dokumen penyesuaian berjenis `opening`, hanya Owner & Akuntan.
 */
class OpeningStockResource extends StockAdjustmentResource
{
    protected static ?string $slug = 'saldo-awal-stok';

    protected static ?int $navigationSort = 53;

    public static function kind(): StockAdjustmentKind
    {
        return StockAdjustmentKind::Opening;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('viewAnyOpening', StockAdjustment::class) ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->can('createOpening', StockAdjustment::class) ?? false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOpeningStocks::route('/'),
            'create' => CreateOpeningStock::route('/create'),
            'view' => ViewOpeningStock::route('/{record}'),
            'edit' => EditOpeningStock::route('/{record}/edit'),
        ];
    }
}

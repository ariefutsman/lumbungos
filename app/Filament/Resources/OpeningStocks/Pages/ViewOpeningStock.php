<?php

declare(strict_types=1);

namespace App\Filament\Resources\OpeningStocks\Pages;

use App\Filament\Resources\OpeningStocks\OpeningStockResource;
use App\Filament\Resources\StockAdjustments\Pages\ViewStockAdjustment;

class ViewOpeningStock extends ViewStockAdjustment
{
    protected static string $resource = OpeningStockResource::class;
}

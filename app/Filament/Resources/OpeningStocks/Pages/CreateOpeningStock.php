<?php

declare(strict_types=1);

namespace App\Filament\Resources\OpeningStocks\Pages;

use App\Filament\Resources\OpeningStocks\OpeningStockResource;
use App\Filament\Resources\StockAdjustments\Pages\CreateStockAdjustment;

class CreateOpeningStock extends CreateStockAdjustment
{
    protected static string $resource = OpeningStockResource::class;
}

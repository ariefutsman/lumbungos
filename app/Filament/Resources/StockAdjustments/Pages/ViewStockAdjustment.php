<?php

declare(strict_types=1);

namespace App\Filament\Resources\StockAdjustments\Pages;

use App\Domain\Inventory\Actions\PostStockAdjustmentAction;
use App\Filament\Resources\Concerns\StockDocumentActions;
use App\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use Filament\Resources\Pages\ViewRecord;

class ViewStockAdjustment extends ViewRecord
{
    use StockDocumentActions;

    protected static string $resource = StockAdjustmentResource::class;

    protected function postAction(): object
    {
        return app(PostStockAdjustmentAction::class);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\StockTransfers\Pages;

use App\Domain\Inventory\Actions\PostStockTransferAction;
use App\Filament\Resources\Concerns\StockDocumentActions;
use App\Filament\Resources\StockTransfers\StockTransferResource;
use Filament\Resources\Pages\ViewRecord;

class ViewStockTransfer extends ViewRecord
{
    use StockDocumentActions;

    protected static string $resource = StockTransferResource::class;

    protected function postAction(): object
    {
        return app(PostStockTransferAction::class);
    }
}

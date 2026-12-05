<?php

declare(strict_types=1);

namespace App\Filament\Resources\StockOpnames\Pages;

use App\Domain\Inventory\Actions\PostStockOpnameAction;
use App\Filament\Resources\Concerns\StockDocumentActions;
use App\Filament\Resources\StockOpnames\StockOpnameResource;
use Filament\Resources\Pages\ViewRecord;

class ViewStockOpname extends ViewRecord
{
    use StockDocumentActions;

    protected static string $resource = StockOpnameResource::class;

    protected function postAction(): object
    {
        return app(PostStockOpnameAction::class);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\CashOuts\Pages;

use App\Filament\Resources\CashOuts\CashOutResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCashOuts extends ListRecords
{
    protected static string $resource = CashOutResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}

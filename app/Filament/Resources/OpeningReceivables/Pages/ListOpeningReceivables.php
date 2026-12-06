<?php

declare(strict_types=1);

namespace App\Filament\Resources\OpeningReceivables\Pages;

use App\Filament\Resources\OpeningReceivables\OpeningReceivableResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListOpeningReceivables extends ListRecords
{
    protected static string $resource = OpeningReceivableResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}

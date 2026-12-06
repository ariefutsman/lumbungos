<?php

declare(strict_types=1);

namespace App\Filament\Resources\OpeningPayables\Pages;

use App\Filament\Resources\OpeningPayables\OpeningPayableResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListOpeningPayables extends ListRecords
{
    protected static string $resource = OpeningPayableResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}

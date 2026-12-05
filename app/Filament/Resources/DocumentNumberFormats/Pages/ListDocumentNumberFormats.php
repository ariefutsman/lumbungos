<?php

declare(strict_types=1);

namespace App\Filament\Resources\DocumentNumberFormats\Pages;

use App\Filament\Resources\DocumentNumberFormats\DocumentNumberFormatResource;
use Filament\Resources\Pages\ListRecords;

class ListDocumentNumberFormats extends ListRecords
{
    protected static string $resource = DocumentNumberFormatResource::class;
}

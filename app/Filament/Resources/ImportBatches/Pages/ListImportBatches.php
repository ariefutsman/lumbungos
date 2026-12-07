<?php

declare(strict_types=1);

namespace App\Filament\Resources\ImportBatches\Pages;

use App\Filament\Pages\Settings\ImportData;
use App\Filament\Resources\ImportBatches\ImportBatchResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListImportBatches extends ListRecords
{
    protected static string $resource = ImportBatchResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')
                ->label(__('import.page.title'))
                ->icon('heroicon-o-arrow-up-tray')
                ->visible(fn (): bool => ImportData::canAccess())
                ->url(ImportData::getUrl()),
        ];
    }
}

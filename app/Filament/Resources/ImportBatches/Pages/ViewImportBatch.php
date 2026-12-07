<?php

declare(strict_types=1);

namespace App\Filament\Resources\ImportBatches\Pages;

use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Import\Models\ImportBatch;
use App\Filament\Pages\Settings\ImportData;
use App\Filament\Resources\ImportBatches\ImportBatchResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewImportBatch extends ViewRecord
{
    protected static string $resource = ImportBatchResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ImportBatchResource::runAction()->after(fn () => $this->refreshFormData([])),
            ImportBatchResource::errorFileAction(),
            Action::make('again')
                ->label(__('import.actions.again'))
                ->color('gray')
                ->url(fn (ImportBatch $record): string => ImportData::getUrl(['jenis' => $record->type->value])),
        ];
    }

    public function getPollingInterval(): ?string
    {
        /** @var ImportBatch $record */
        $record = $this->getRecord();

        return in_array($record->status, [ImportStatus::Queued, ImportStatus::Processing], true) ? '3s' : null;
    }
}

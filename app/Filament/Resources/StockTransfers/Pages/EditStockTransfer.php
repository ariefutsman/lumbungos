<?php

declare(strict_types=1);

namespace App\Filament\Resources\StockTransfers\Pages;

use App\Domain\Inventory\Actions\SaveStockTransferAction;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Inventory\Models\StockTransferLine;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\StockTransfers\StockTransferResource;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditStockTransfer extends EditRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = StockTransferResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var StockTransfer $record */
        $record = $this->getRecord();

        return [
            'date' => $record->date->toDateString(),
            'warehouse_id' => $record->warehouse_id,
            'to_warehouse_id' => $record->to_warehouse_id,
            'notes' => $record->notes,
            'lines' => $record->lines()->get()->map(fn (StockTransferLine $line): array => [
                'product_id' => $line->product_id,
                'unit_id' => $line->unit_id,
                'quantity' => (string) $line->quantity,
                'notes' => $line->notes,
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();

        /** @var StockTransfer $record */
        return $this->runDomainAction(fn () => app(SaveStockTransferAction::class)->execute($user, $data, $record));
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return __('inventory.document.saved');
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}

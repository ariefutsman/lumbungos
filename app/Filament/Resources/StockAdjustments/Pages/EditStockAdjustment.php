<?php

declare(strict_types=1);

namespace App\Filament\Resources\StockAdjustments\Pages;

use App\Domain\Inventory\Actions\SaveStockAdjustmentAction;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockAdjustmentLine;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Hanya draft yang bisa diubah (StockDocumentPolicy::update).
 */
class EditStockAdjustment extends EditRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = StockAdjustmentResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var StockAdjustment $record */
        $record = $this->getRecord();

        return [
            'date' => $record->date->toDateString(),
            'warehouse_id' => $record->warehouse_id,
            'notes' => $record->notes,
            'lines' => $record->lines()->get()->map(fn (StockAdjustmentLine $line): array => [
                'product_id' => $line->product_id,
                'unit_id' => $line->unit_id,
                'direction' => $line->direction->value,
                'quantity' => (string) $line->quantity,
                'unit_cost' => $line->unit_cost === null ? null : (string) $line->unit_cost,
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

        /** @var StockAdjustment $record */
        return $this->runDomainAction(fn () => app(SaveStockAdjustmentAction::class)->execute($user, $data, $record));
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

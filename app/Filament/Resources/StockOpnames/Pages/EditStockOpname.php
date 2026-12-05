<?php

declare(strict_types=1);

namespace App\Filament\Resources\StockOpnames\Pages;

use App\Domain\Inventory\Actions\SaveStockOpnameAction;
use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Inventory\Models\StockOpnameLine;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\StockOpnames\StockOpnameResource;
use App\Filament\Support\QuantityInput;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditStockOpname extends EditRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = StockOpnameResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var StockOpname $record */
        $record = $this->getRecord();

        return [
            'date' => $record->date->toDateString(),
            'warehouse_id' => $record->warehouse_id,
            'notes' => $record->notes,
            'lines' => $record->lines()->get()->map(fn (StockOpnameLine $line): array => [
                'product_id' => $line->product_id,
                'system_quantity' => QuantityInput::trim((string) $line->system_quantity),
                'physical_quantity' => (string) $line->physical_quantity,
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

        /** @var StockOpname $record */
        return $this->runDomainAction(fn () => app(SaveStockOpnameAction::class)->execute($user, $data, $record));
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

<?php

declare(strict_types=1);

namespace App\Filament\Resources\Products\Pages;

use App\Domain\Inventory\Actions\DeleteProductAction;
use App\Domain\Inventory\Actions\SaveProductAction;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\ProductUnit;
use App\Filament\Concerns\FillsFormWithPlainValues;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\Products\ProductResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * @property Product $record
 */
class EditProduct extends EditRecord
{
    use FillsFormWithPlainValues {
        mutateFormDataBeforeFill as plainValues;
    }
    use HandlesDomainExceptions;

    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->using(fn (Product $record): bool => $this->runDomainAction(function () use ($record): bool {
                    app(DeleteProductAction::class)->execute($record);

                    return true;
                })),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data = $this->plainValues($data);
        $data['conversions'] = $this->record->units()
            ->where('unit_id', '!=', $this->record->base_unit_id)
            ->orderBy('ratio')
            ->get()
            ->map(fn (ProductUnit $unit): array => ['unit_id' => $unit->unit_id, 'ratio' => (string) $unit->ratio])
            ->all();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Product $record */
        return $this->runDomainAction(fn () => app(SaveProductAction::class)->execute($data, $record));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

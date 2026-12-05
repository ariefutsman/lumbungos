<?php

declare(strict_types=1);

namespace App\Filament\Resources\TaxRates\Pages;

use App\Domain\Tax\Actions\DeleteTaxRateAction;
use App\Domain\Tax\Actions\SaveTaxRateAction;
use App\Domain\Tax\Models\TaxRate;
use App\Filament\Concerns\FillsFormWithPlainValues;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\TaxRates\TaxRateResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditTaxRate extends EditRecord
{
    use FillsFormWithPlainValues;
    use HandlesDomainExceptions;

    protected static string $resource = TaxRateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->using(fn (TaxRate $record): bool => $this->runDomainAction(function () use ($record): bool {
                    app(DeleteTaxRateAction::class)->execute($record);

                    return true;
                })),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var TaxRate $record */
        return $this->runDomainAction(fn () => app(SaveTaxRateAction::class)->execute($data, $record));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

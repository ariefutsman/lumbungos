<?php

declare(strict_types=1);

namespace App\Filament\Resources\TaxRates\Pages;

use App\Domain\Tax\Actions\SaveTaxRateAction;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\TaxRates\TaxRateResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateTaxRate extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = TaxRateResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->runDomainAction(fn () => app(SaveTaxRateAction::class)->execute($data));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

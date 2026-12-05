<?php

declare(strict_types=1);

namespace App\Filament\Resources\Suppliers\Pages;

use App\Domain\Purchasing\Actions\SaveSupplierAction;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\Suppliers\SupplierResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateSupplier extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = SupplierResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->runDomainAction(fn () => app(SaveSupplierAction::class)->execute($data));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

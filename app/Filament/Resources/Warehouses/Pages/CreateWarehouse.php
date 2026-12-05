<?php

declare(strict_types=1);

namespace App\Filament\Resources\Warehouses\Pages;

use App\Domain\Tenancy\Actions\CreateWarehouseAction;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\Warehouses\WarehouseResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateWarehouse extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = WarehouseResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->runDomainAction(fn () => app(CreateWarehouseAction::class)->execute($data));
    }
}

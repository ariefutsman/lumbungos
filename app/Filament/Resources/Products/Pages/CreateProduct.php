<?php

declare(strict_types=1);

namespace App\Filament\Resources\Products\Pages;

use App\Domain\Inventory\Actions\SaveProductAction;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\Products\ProductResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateProduct extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = ProductResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->runDomainAction(fn () => app(SaveProductAction::class)->execute($data));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\Suppliers\Pages;

use App\Domain\Purchasing\Actions\DeleteSupplierAction;
use App\Domain\Purchasing\Actions\SaveSupplierAction;
use App\Domain\Purchasing\Models\Supplier;
use App\Filament\Concerns\FillsFormWithPlainValues;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\Suppliers\SupplierResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditSupplier extends EditRecord
{
    use FillsFormWithPlainValues;
    use HandlesDomainExceptions;

    protected static string $resource = SupplierResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->using(fn (Supplier $record): bool => $this->runDomainAction(function () use ($record): bool {
                    app(DeleteSupplierAction::class)->execute($record);

                    return true;
                })),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Supplier $record */
        return $this->runDomainAction(fn () => app(SaveSupplierAction::class)->execute($data, $record));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

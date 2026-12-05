<?php

declare(strict_types=1);

namespace App\Filament\Resources\Customers\Pages;

use App\Domain\Sales\Actions\DeleteCustomerAction;
use App\Domain\Sales\Actions\SaveCustomerAction;
use App\Domain\Sales\Models\Customer;
use App\Filament\Concerns\FillsFormWithPlainValues;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\Customers\CustomerResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditCustomer extends EditRecord
{
    use FillsFormWithPlainValues;
    use HandlesDomainExceptions;

    protected static string $resource = CustomerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->using(fn (Customer $record): bool => $this->runDomainAction(function () use ($record): bool {
                    app(DeleteCustomerAction::class)->execute($record);

                    return true;
                })),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Customer $record */
        return $this->runDomainAction(fn () => app(SaveCustomerAction::class)->execute($data, $record));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\CashBankAccounts\Pages;

use App\Domain\CashBank\Actions\SaveCashBankAccountAction;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\CashBankAccounts\CashBankAccountResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateCashBankAccount extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = CashBankAccountResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->runDomainAction(fn () => app(SaveCashBankAccountAction::class)->execute($data));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\BankImportProfiles\Pages;

use App\Domain\CashBank\Actions\SaveBankImportProfileAction;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\BankImportProfiles\BankImportProfileResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateBankImportProfile extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = BankImportProfileResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->runDomainAction(fn () => app(SaveBankImportProfileAction::class)->execute($data));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

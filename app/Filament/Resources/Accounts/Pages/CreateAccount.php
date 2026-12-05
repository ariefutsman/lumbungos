<?php

declare(strict_types=1);

namespace App\Filament\Resources\Accounts\Pages;

use App\Domain\Accounting\Actions\SaveAccountAction;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\Accounts\AccountResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateAccount extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = AccountResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->runDomainAction(fn () => app(SaveAccountAction::class)->execute($data));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

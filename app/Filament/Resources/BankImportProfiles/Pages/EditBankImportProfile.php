<?php

declare(strict_types=1);

namespace App\Filament\Resources\BankImportProfiles\Pages;

use App\Domain\CashBank\Actions\SaveBankImportProfileAction;
use App\Domain\CashBank\Models\BankImportProfile;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\BankImportProfiles\BankImportProfileResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditBankImportProfile extends EditRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = BankImportProfileResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var BankImportProfile $record */
        return $this->runDomainAction(fn () => app(SaveBankImportProfileAction::class)->execute($data, $record));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

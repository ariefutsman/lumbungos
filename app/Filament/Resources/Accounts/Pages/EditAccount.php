<?php

declare(strict_types=1);

namespace App\Filament\Resources\Accounts\Pages;

use App\Domain\Accounting\Actions\DeleteAccountAction;
use App\Domain\Accounting\Actions\SaveAccountAction;
use App\Domain\Accounting\Models\Account;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\Accounts\AccountResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditAccount extends EditRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = AccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->using(fn (Account $record): bool => $this->runDomainAction(function () use ($record): bool {
                    app(DeleteAccountAction::class)->execute($record);

                    return true;
                })),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Account $record */
        return $this->runDomainAction(fn () => app(SaveAccountAction::class)->execute($data, $record));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

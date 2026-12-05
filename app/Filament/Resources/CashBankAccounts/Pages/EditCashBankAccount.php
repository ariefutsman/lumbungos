<?php

declare(strict_types=1);

namespace App\Filament\Resources\CashBankAccounts\Pages;

use App\Domain\CashBank\Actions\DeleteCashBankAccountAction;
use App\Domain\CashBank\Actions\SaveCashBankAccountAction;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Filament\Concerns\FillsFormWithPlainValues;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\CashBankAccounts\CashBankAccountResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * @property CashBankAccount $record
 */
class EditCashBankAccount extends EditRecord
{
    use FillsFormWithPlainValues {
        mutateFormDataBeforeFill as plainValues;
    }
    use HandlesDomainExceptions;

    protected static string $resource = CashBankAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->using(fn (CashBankAccount $record): bool => $this->runDomainAction(function () use ($record): bool {
                    app(DeleteCashBankAccountAction::class)->execute($record);

                    return true;
                })),
        ];
    }

    /**
     * Nama dan status aktif rekening adalah milik akun COA-nya.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [
            ...$this->plainValues($data),
            'account_code' => $this->record->account->code,
            'name' => $this->record->account->name,
            'is_active' => $this->record->account->is_active,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var CashBankAccount $record */
        return $this->runDomainAction(fn () => app(SaveCashBankAccountAction::class)->execute($data, $record));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

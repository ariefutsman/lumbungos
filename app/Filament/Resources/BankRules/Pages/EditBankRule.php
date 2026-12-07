<?php

declare(strict_types=1);

namespace App\Filament\Resources\BankRules\Pages;

use App\Domain\CashBank\Actions\SaveBankRuleAction;
use App\Domain\CashBank\Models\BankRule;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\BankRules\BankRuleResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditBankRule extends EditRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = BankRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var BankRule $record */
        return $this->runDomainAction(fn () => app(SaveBankRuleAction::class)->execute($data, $record));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

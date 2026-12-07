<?php

declare(strict_types=1);

namespace App\Filament\Resources\BankRules\Pages;

use App\Domain\CashBank\Actions\SaveBankRuleAction;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\BankRules\BankRuleResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateBankRule extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = BankRuleResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->runDomainAction(fn () => app(SaveBankRuleAction::class)->execute($data));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

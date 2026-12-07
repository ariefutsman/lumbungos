<?php

declare(strict_types=1);

namespace App\Filament\Resources\BankRules\Pages;

use App\Filament\Resources\BankRules\BankRuleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBankRules extends ListRecords
{
    protected static string $resource = BankRuleResource::class;

    public function getSubheading(): ?string
    {
        return __('bank.rule.subheading');
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}

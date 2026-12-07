<?php

declare(strict_types=1);

namespace App\Filament\Resources\BankImportProfiles\Pages;

use App\Filament\Resources\BankImportProfiles\BankImportProfileResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBankImportProfiles extends ListRecords
{
    protected static string $resource = BankImportProfileResource::class;

    public function getSubheading(): ?string
    {
        return __('bank.profile.subheading');
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}

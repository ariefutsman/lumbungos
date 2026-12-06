<?php

declare(strict_types=1);

namespace App\Filament\Resources\CashOuts\Pages;

use App\Domain\CashBank\Enums\CashTransactionType;
use App\Filament\Resources\CashOuts\CashOutResource;
use App\Filament\Resources\Concerns\SavesCashTransaction;
use Filament\Resources\Pages\EditRecord;

class EditCashOut extends EditRecord
{
    use SavesCashTransaction;

    protected static string $resource = CashOutResource::class;

    protected function cashType(): CashTransactionType
    {
        return CashTransactionType::Out;
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}

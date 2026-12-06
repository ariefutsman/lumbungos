<?php

declare(strict_types=1);

namespace App\Filament\Resources\CashOuts\Pages;

use App\Domain\CashBank\Enums\CashTransactionType;
use App\Filament\Resources\CashOuts\CashOutResource;
use App\Filament\Resources\Concerns\SavesCashTransaction;
use Filament\Resources\Pages\CreateRecord;

class CreateCashOut extends CreateRecord
{
    use SavesCashTransaction;

    protected static string $resource = CashOutResource::class;

    protected static bool $canCreateAnother = false;

    protected function cashType(): CashTransactionType
    {
        return CashTransactionType::Out;
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\CashIns\Pages;

use App\Domain\CashBank\Enums\CashTransactionType;
use App\Filament\Resources\CashIns\CashInResource;
use App\Filament\Resources\Concerns\SavesCashTransaction;
use Filament\Resources\Pages\CreateRecord;

class CreateCashIn extends CreateRecord
{
    use SavesCashTransaction;

    protected static string $resource = CashInResource::class;

    protected static bool $canCreateAnother = false;

    protected function cashType(): CashTransactionType
    {
        return CashTransactionType::In;
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\CashTransfers\Pages;

use App\Domain\CashBank\Enums\CashTransactionType;
use App\Filament\Resources\CashTransfers\CashTransferResource;
use App\Filament\Resources\Concerns\SavesCashTransaction;
use Filament\Resources\Pages\CreateRecord;

class CreateCashTransfer extends CreateRecord
{
    use SavesCashTransaction;

    protected static string $resource = CashTransferResource::class;

    protected static bool $canCreateAnother = false;

    protected function cashType(): CashTransactionType
    {
        return CashTransactionType::Transfer;
    }
}

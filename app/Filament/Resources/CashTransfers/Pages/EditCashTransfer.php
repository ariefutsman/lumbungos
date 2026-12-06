<?php

declare(strict_types=1);

namespace App\Filament\Resources\CashTransfers\Pages;

use App\Domain\CashBank\Enums\CashTransactionType;
use App\Filament\Resources\CashTransfers\CashTransferResource;
use App\Filament\Resources\Concerns\SavesCashTransaction;
use Filament\Resources\Pages\EditRecord;

class EditCashTransfer extends EditRecord
{
    use SavesCashTransaction;

    protected static string $resource = CashTransferResource::class;

    protected function cashType(): CashTransactionType
    {
        return CashTransactionType::Transfer;
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}

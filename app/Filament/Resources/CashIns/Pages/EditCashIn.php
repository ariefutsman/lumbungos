<?php

declare(strict_types=1);

namespace App\Filament\Resources\CashIns\Pages;

use App\Domain\CashBank\Enums\CashTransactionType;
use App\Filament\Resources\CashIns\CashInResource;
use App\Filament\Resources\Concerns\SavesCashTransaction;
use Filament\Resources\Pages\EditRecord;

class EditCashIn extends EditRecord
{
    use SavesCashTransaction;

    protected static string $resource = CashInResource::class;

    protected function cashType(): CashTransactionType
    {
        return CashTransactionType::In;
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}

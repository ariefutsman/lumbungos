<?php

declare(strict_types=1);

namespace App\Filament\Resources\CashTransfers\Pages;

use App\Filament\Resources\CashTransfers\CashTransferResource;
use App\Filament\Resources\Concerns\CashDocumentActions;
use Filament\Resources\Pages\ViewRecord;

class ViewCashTransfer extends ViewRecord
{
    use CashDocumentActions;

    protected static string $resource = CashTransferResource::class;
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\CashOuts\Pages;

use App\Filament\Resources\CashOuts\CashOutResource;
use App\Filament\Resources\Concerns\CashDocumentActions;
use Filament\Resources\Pages\ViewRecord;

class ViewCashOut extends ViewRecord
{
    use CashDocumentActions;

    protected static string $resource = CashOutResource::class;
}

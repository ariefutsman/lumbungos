<?php

declare(strict_types=1);

namespace App\Filament\Resources\CashIns\Pages;

use App\Filament\Resources\CashIns\CashInResource;
use App\Filament\Resources\Concerns\CashDocumentActions;
use Filament\Resources\Pages\ViewRecord;

class ViewCashIn extends ViewRecord
{
    use CashDocumentActions;

    protected static string $resource = CashInResource::class;
}

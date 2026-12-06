<?php

declare(strict_types=1);

namespace App\Filament\Resources\OpeningPayables\Pages;

use App\Domain\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Filament\Resources\Concerns\PurchaseDocumentActions;
use App\Filament\Resources\OpeningPayables\OpeningPayableResource;
use Filament\Resources\Pages\ViewRecord;

class ViewOpeningPayable extends ViewRecord
{
    use PurchaseDocumentActions;

    protected static string $resource = OpeningPayableResource::class;

    protected function postAction(): object
    {
        return app(PostPurchaseInvoiceAction::class);
    }
}

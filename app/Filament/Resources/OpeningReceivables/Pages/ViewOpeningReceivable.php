<?php

declare(strict_types=1);

namespace App\Filament\Resources\OpeningReceivables\Pages;

use App\Domain\Sales\Actions\PostSalesInvoiceAction;
use App\Filament\Resources\Concerns\SalesDocumentActions;
use App\Filament\Resources\OpeningReceivables\OpeningReceivableResource;
use Filament\Resources\Pages\ViewRecord;

class ViewOpeningReceivable extends ViewRecord
{
    use SalesDocumentActions;

    protected static string $resource = OpeningReceivableResource::class;

    protected function postAction(): object
    {
        return app(PostSalesInvoiceAction::class);
    }
}

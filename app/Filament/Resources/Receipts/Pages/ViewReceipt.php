<?php

declare(strict_types=1);

namespace App\Filament\Resources\Receipts\Pages;

use App\Domain\Sales\Actions\PostReceiptAction;
use App\Filament\Resources\Concerns\SalesDocumentActions;
use App\Filament\Resources\Receipts\ReceiptResource;
use App\Filament\Support\ApplyDepositAction;
use App\Filament\Support\RefundDepositAction;
use App\Filament\Support\VoidDepositAllocationAction;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewReceipt extends ViewRecord
{
    use SalesDocumentActions;

    protected static string $resource = ReceiptResource::class;

    protected function postAction(): object
    {
        return app(PostReceiptAction::class);
    }

    /**
     * @return list<Action>
     */
    protected function extraHeaderActions(): array
    {
        return [ApplyDepositAction::make(), RefundDepositAction::make(), VoidDepositAllocationAction::make()];
    }
}

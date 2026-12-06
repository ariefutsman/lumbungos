<?php

declare(strict_types=1);

namespace App\Filament\Resources\SalesReturns\Pages;

use App\Domain\Sales\Actions\PostSalesReturnAction;
use App\Filament\Resources\Concerns\SalesDocumentActions;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Filament\Support\ApplyDepositAction;
use App\Filament\Support\RefundDepositAction;
use App\Filament\Support\VoidDepositAllocationAction;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewSalesReturn extends ViewRecord
{
    use SalesDocumentActions;

    protected static string $resource = SalesReturnResource::class;

    protected function postAction(): object
    {
        return app(PostSalesReturnAction::class);
    }

    /**
     * @return list<Action>
     */
    protected function extraHeaderActions(): array
    {
        return [ApplyDepositAction::make(), RefundDepositAction::make(), VoidDepositAllocationAction::make()];
    }
}

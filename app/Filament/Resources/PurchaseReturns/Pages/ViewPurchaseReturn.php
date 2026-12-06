<?php

declare(strict_types=1);

namespace App\Filament\Resources\PurchaseReturns\Pages;

use App\Domain\Purchasing\Actions\PostPurchaseReturnAction;
use App\Filament\Resources\Concerns\PurchaseDocumentActions;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnResource;
use App\Filament\Support\ApplySupplierDepositAction;
use App\Filament\Support\RefundDepositAction;
use App\Filament\Support\VoidDepositAllocationAction;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewPurchaseReturn extends ViewRecord
{
    use PurchaseDocumentActions;

    protected static string $resource = PurchaseReturnResource::class;

    protected function postAction(): object
    {
        return app(PostPurchaseReturnAction::class);
    }

    /**
     * @return list<Action>
     */
    protected function extraHeaderActions(): array
    {
        return [ApplySupplierDepositAction::make(), RefundDepositAction::make(), VoidDepositAllocationAction::make()];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\SupplierPayments\Pages;

use App\Domain\Purchasing\Actions\PostSupplierPaymentAction;
use App\Filament\Resources\Concerns\PurchaseDocumentActions;
use App\Filament\Resources\SupplierPayments\SupplierPaymentResource;
use App\Filament\Support\ApplySupplierDepositAction;
use App\Filament\Support\RefundDepositAction;
use App\Filament\Support\VoidDepositAllocationAction;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewSupplierPayment extends ViewRecord
{
    use PurchaseDocumentActions;

    protected static string $resource = SupplierPaymentResource::class;

    protected function postAction(): object
    {
        return app(PostSupplierPaymentAction::class);
    }

    /**
     * @return list<Action>
     */
    protected function extraHeaderActions(): array
    {
        return [ApplySupplierDepositAction::make(), RefundDepositAction::make(), VoidDepositAllocationAction::make()];
    }
}

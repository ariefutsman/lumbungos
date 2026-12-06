<?php

declare(strict_types=1);

namespace App\Filament\Resources\PurchaseInvoices\Pages;

use App\Domain\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Filament\Resources\Concerns\PurchaseDocumentActions;
use App\Filament\Resources\PurchaseInvoices\PurchaseInvoiceResource;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnResource;
use App\Filament\Resources\SupplierPayments\SupplierPaymentResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewPurchaseInvoice extends ViewRecord
{
    use PurchaseDocumentActions;

    protected static string $resource = PurchaseInvoiceResource::class;

    protected function postAction(): object
    {
        return app(PostPurchaseInvoiceAction::class);
    }

    /**
     * @return list<Action>
     */
    protected function extraHeaderActions(): array
    {
        return [
            Action::make('pay')
                ->label(__('purchasing.invoice.pay'))
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('gray')
                ->visible(fn (PurchaseInvoice $record): bool => $record->isPosted() && $record->amount_due->isPositive() && $this->user()->can('create', SupplierPayment::class))
                ->url(fn (PurchaseInvoice $record): string => SupplierPaymentResource::getUrl('create', ['invoice' => $record->id])),
            Action::make('return')
                ->label(__('purchasing.invoice.make_return'))
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->visible(fn (PurchaseInvoice $record): bool => $record->isPosted() && $this->user()->can('create', PurchaseReturn::class)
                    && $record->lines()->whereColumn('base_quantity', '>', 'returned_quantity')->whereHas('product', fn ($query) => $query->where('type', '!=', 'service'))->exists())
                ->url(fn (PurchaseInvoice $record): string => PurchaseReturnResource::getUrl('create', ['invoice' => $record->id])),
        ];
    }
}

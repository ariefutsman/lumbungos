<?php

declare(strict_types=1);

namespace App\Filament\Resources\SalesInvoices\Pages;

use App\Domain\Sales\Actions\PostSalesInvoiceAction;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Sales\Services\CreditLimitService;
use App\Domain\Sales\Services\SalesInvoicePdf;
use App\Filament\Resources\Concerns\SalesDocumentActions;
use App\Filament\Resources\Receipts\ReceiptResource;
use App\Filament\Resources\SalesInvoices\SalesInvoiceResource;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ViewSalesInvoice extends ViewRecord
{
    use SalesDocumentActions;

    protected static string $resource = SalesInvoiceResource::class;

    protected function postAction(): object
    {
        return app(PostSalesInvoiceAction::class);
    }

    protected function postWarning(SalesInvoice|SalesReturn|Payment $record): ?string
    {
        return $record instanceof SalesInvoice ? app(CreditLimitService::class)->warning($record) : null;
    }

    /**
     * @return list<Action>
     */
    protected function extraHeaderActions(): array
    {
        return [
            Action::make('receive')
                ->label(__('sales.invoice.receive'))
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('gray')
                ->visible(fn (SalesInvoice $record): bool => $record->isPosted() && $record->amount_due->isPositive() && $this->user()->can('create', Payment::class))
                ->url(fn (SalesInvoice $record): string => ReceiptResource::getUrl('create', ['invoice' => $record->id])),
            Action::make('return')
                ->label(__('sales.invoice.make_return'))
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->visible(fn (SalesInvoice $record): bool => $record->isPosted() && $this->user()->can('create', SalesReturn::class)
                    && $record->lines()->whereColumn('base_quantity', '>', 'returned_quantity')->exists())
                ->url(fn (SalesInvoice $record): string => SalesReturnResource::getUrl('create', ['invoice' => $record->id])),
            Action::make('pdf')
                ->label(__('sales.invoice.pdf'))
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->visible(fn (SalesInvoice $record): bool => $record->isPosted())
                ->action(function (SalesInvoice $record): StreamedResponse {
                    $pdf = app(SalesInvoicePdf::class);

                    return response()->streamDownload(fn () => print ($pdf->render($record)), $pdf->filename($record), ['Content-Type' => 'application/pdf']);
                }),
        ];
    }
}

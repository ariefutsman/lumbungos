<?php

declare(strict_types=1);

namespace App\Filament\Resources\PurchaseInvoices\Pages;

use App\Domain\Purchasing\Actions\SavePurchaseInvoiceAction;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseInvoiceLine;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\PurchaseInvoices\PurchaseInvoiceResource;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Hanya draft yang bisa diubah (PurchaseDocumentPolicy::update).
 */
class EditPurchaseInvoice extends EditRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = PurchaseInvoiceResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var PurchaseInvoice $record */
        $record = $this->getRecord();

        return [
            'kind' => $record->kind->value,
            'date' => $record->date->toDateString(),
            'supplier_id' => $record->supplier_id,
            'warehouse_id' => $record->warehouse_id,
            'payment_term_days' => $record->payment_term_days,
            'due_date' => $record->due_date->toDateString(),
            'reference' => $record->reference,
            'prices_include_vat' => $record->prices_include_vat,
            'vat_rate_id' => $record->vat_rate_id,
            'withholding_rate_id' => $record->withholding_rate_id,
            'tax_invoice_number' => $record->tax_invoice_number,
            'tax_invoice_date' => $record->tax_invoice_date?->toDateString(),
            'document_discount' => $record->document_discount->isZero() ? null : $record->document_discount->toDecimalString(),
            'additional_cost' => $record->additional_cost->isZero() ? null : $record->additional_cost->toDecimalString(),
            'notes' => $record->notes,
            'lines' => $record->lines()->get()->map(fn (PurchaseInvoiceLine $line): array => [
                'product_id' => $line->product_id,
                'unit_id' => $line->unit_id,
                'quantity' => (string) $line->quantity,
                'unit_price' => $line->unit_price->toDecimalString(),
                'discount_percent' => $line->discount_percent === null ? null : (string) $line->discount_percent,
                'discount' => $line->discount_percent === null && ! $line->discount->isZero() ? $line->discount->toDecimalString() : null,
                'notes' => $line->notes,
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();

        /** @var PurchaseInvoice $record */
        return $this->runDomainAction(fn () => app(SavePurchaseInvoiceAction::class)->execute($user, $data, $record));
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return __('sales.document.saved');
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}

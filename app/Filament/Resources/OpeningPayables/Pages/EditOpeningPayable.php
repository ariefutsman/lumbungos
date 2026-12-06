<?php

declare(strict_types=1);

namespace App\Filament\Resources\OpeningPayables\Pages;

use App\Domain\Purchasing\Actions\SavePurchaseInvoiceAction;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\OpeningPayables\OpeningPayableResource;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Hanya draft yang bisa diubah (PurchaseDocumentPolicy::update).
 */
class EditOpeningPayable extends EditRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = OpeningPayableResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var PurchaseInvoice $record */
        $record = $this->getRecord();

        return [
            'date' => $record->date->toDateString(),
            'supplier_id' => $record->supplier_id,
            'branch_id' => $record->branch_id,
            'reference' => $record->reference,
            'payment_term_days' => $record->payment_term_days,
            'due_date' => $record->due_date->toDateString(),
            'opening_amount' => $record->payable->toDecimalString(),
            'notes' => $record->notes,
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
        return $this->runDomainAction(fn () => app(SavePurchaseInvoiceAction::class)->execute($user, ['kind' => $record->kind->value, ...$data], $record));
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

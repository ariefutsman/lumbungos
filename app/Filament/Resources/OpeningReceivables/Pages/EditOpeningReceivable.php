<?php

declare(strict_types=1);

namespace App\Filament\Resources\OpeningReceivables\Pages;

use App\Domain\Sales\Actions\SaveSalesInvoiceAction;
use App\Domain\Sales\Models\SalesInvoice;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\OpeningReceivables\OpeningReceivableResource;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Hanya draft yang bisa diubah (SalesDocumentPolicy::update).
 */
class EditOpeningReceivable extends EditRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = OpeningReceivableResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var SalesInvoice $record */
        $record = $this->getRecord();

        return [
            'date' => $record->date->toDateString(),
            'customer_id' => $record->customer_id,
            'branch_id' => $record->branch_id,
            'reference' => $record->reference,
            'payment_term_days' => $record->payment_term_days,
            'due_date' => $record->due_date->toDateString(),
            'opening_amount' => $record->total->toDecimalString(),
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

        /** @var SalesInvoice $record */
        return $this->runDomainAction(fn () => app(SaveSalesInvoiceAction::class)->execute($user, ['kind' => $record->kind->value, ...$data], $record));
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

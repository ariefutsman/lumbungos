<?php

declare(strict_types=1);

namespace App\Filament\Resources\Receipts\Pages;

use App\Domain\Sales\Actions\SaveReceiptAction;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\PaymentAllocation;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\Receipts\ReceiptResource;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditReceipt extends EditRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = ReceiptResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Payment $record */
        $record = $this->getRecord();

        return [
            'date' => $record->date->toDateString(),
            'customer_id' => $record->customer_id,
            'branch_id' => $record->branch_id,
            'cash_bank_account_id' => $record->cash_bank_account_id,
            'amount' => $record->amount->toDecimalString(),
            'reference' => $record->reference,
            'notes' => $record->notes,
            'allocations' => $record->allocations()->get()->map(fn (PaymentAllocation $allocation): array => [
                'sales_invoice_id' => $allocation->invoice_id,
                'amount' => $allocation->amount->toDecimalString(),
                'withholding' => $allocation->withholding->isZero() ? null : $allocation->withholding->toDecimalString(),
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

        /** @var Payment $record */
        return $this->runDomainAction(fn () => app(SaveReceiptAction::class)->execute($user, $data, $record));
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

<?php

declare(strict_types=1);

namespace App\Filament\Resources\SupplierPayments\Pages;

use App\Domain\Purchasing\Actions\SaveSupplierPaymentAction;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Sales\Models\PaymentAllocation;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\SupplierPayments\SupplierPaymentResource;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditSupplierPayment extends EditRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = SupplierPaymentResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var SupplierPayment $record */
        $record = $this->getRecord();

        return [
            'date' => $record->date->toDateString(),
            'supplier_id' => $record->supplier_id,
            'branch_id' => $record->branch_id,
            'cash_bank_account_id' => $record->cash_bank_account_id,
            'amount' => $record->amount->toDecimalString(),
            'reference' => $record->reference,
            'notes' => $record->notes,
            'allocations' => $record->allocations()->get()->map(fn (PaymentAllocation $allocation): array => [
                'purchase_invoice_id' => $allocation->invoice_id,
                'amount' => $allocation->amount->toDecimalString(),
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

        /** @var SupplierPayment $record */
        return $this->runDomainAction(fn () => app(SaveSupplierPaymentAction::class)->execute($user, $data, $record));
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

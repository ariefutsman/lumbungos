<?php

declare(strict_types=1);

namespace App\Filament\Resources\PurchaseReturns\Pages;

use App\Domain\Purchasing\Actions\SavePurchaseReturnAction;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\PurchaseReturnLine;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnResource;
use App\Filament\Resources\PurchaseReturns\Schemas\PurchaseReturnForm;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditPurchaseReturn extends EditRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = PurchaseReturnResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var PurchaseReturn $record */
        $record = $this->getRecord();
        $current = $record->lines()->get()->mapWithKeys(fn (PurchaseReturnLine $line): array => [
            $line->purchase_invoice_line_id => ['quantity' => (string) $line->quantity, 'notes' => $line->notes],
        ])->all();

        return [
            'purchase_invoice_id' => $record->purchase_invoice_id,
            'date' => $record->date->toDateString(),
            'warehouse_id' => $record->warehouse_id ?? $record->invoice?->warehouse_id,
            'notes' => $record->notes,
            'lines' => PurchaseReturnForm::lineRows($record->invoice, $current),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();

        /** @var PurchaseReturn $record */
        return $this->runDomainAction(fn () => app(SavePurchaseReturnAction::class)->execute($user, $data, $record));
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

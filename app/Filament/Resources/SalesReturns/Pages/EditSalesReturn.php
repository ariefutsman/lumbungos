<?php

declare(strict_types=1);

namespace App\Filament\Resources\SalesReturns\Pages;

use App\Domain\Sales\Actions\SaveSalesReturnAction;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Sales\Models\SalesReturnLine;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Filament\Resources\SalesReturns\Schemas\SalesReturnForm;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditSalesReturn extends EditRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = SalesReturnResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var SalesReturn $record */
        $record = $this->getRecord();
        $current = $record->lines()->get()->mapWithKeys(fn (SalesReturnLine $line): array => [
            $line->sales_invoice_line_id => ['quantity' => (string) $line->quantity, 'notes' => $line->notes],
        ])->all();

        return [
            'sales_invoice_id' => $record->sales_invoice_id,
            'date' => $record->date->toDateString(),
            'warehouse_id' => $record->warehouse_id ?? $record->invoice?->warehouse_id,
            'notes' => $record->notes,
            'lines' => SalesReturnForm::lineRows($record->invoice, $current),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();

        /** @var SalesReturn $record */
        return $this->runDomainAction(fn () => app(SaveSalesReturnAction::class)->execute($user, $data, $record));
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

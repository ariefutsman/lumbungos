<?php

declare(strict_types=1);

namespace App\Filament\Resources\SalesReturns\Pages;

use App\Domain\Sales\Actions\SaveSalesReturnAction;
use App\Domain\Sales\Models\SalesInvoice;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Filament\Resources\SalesReturns\Schemas\SalesReturnForm;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Url;

class CreateSalesReturn extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = SalesReturnResource::class;

    protected static bool $canCreateAnother = false;

    /** Faktur asal dari tombol "Buat retur" di halaman faktur. */
    #[Url]
    public ?string $invoice = null;

    protected function afterFill(): void
    {
        $invoice = filled($this->invoice) ? SalesInvoice::query()->find((int) $this->invoice) : null;

        if ($invoice !== null && auth()->user()?->can('view', $invoice)) {
            $this->form->fill([
                ...$this->form->getRawState(),
                'sales_invoice_id' => $invoice->id,
                'warehouse_id' => $invoice->warehouse_id,
                'lines' => SalesReturnForm::lineRows($invoice),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();

        return $this->runDomainAction(fn () => app(SaveSalesReturnAction::class)->execute($user, $data));
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return __('sales.document.saved');
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}

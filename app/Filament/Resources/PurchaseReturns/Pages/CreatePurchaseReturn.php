<?php

declare(strict_types=1);

namespace App\Filament\Resources\PurchaseReturns\Pages;

use App\Domain\Purchasing\Actions\SavePurchaseReturnAction;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnResource;
use App\Filament\Resources\PurchaseReturns\Schemas\PurchaseReturnForm;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Url;

class CreatePurchaseReturn extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = PurchaseReturnResource::class;

    protected static bool $canCreateAnother = false;

    /** Faktur asal dari tombol "Buat retur" di halaman faktur. */
    #[Url]
    public ?string $invoice = null;

    protected function afterFill(): void
    {
        $invoice = filled($this->invoice) ? PurchaseInvoice::query()->find((int) $this->invoice) : null;

        if ($invoice !== null && auth()->user()?->can('view', $invoice)) {
            $this->form->fill([
                ...$this->form->getRawState(),
                'purchase_invoice_id' => $invoice->id,
                'warehouse_id' => $invoice->warehouse_id,
                'lines' => PurchaseReturnForm::lineRows($invoice),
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

        return $this->runDomainAction(fn () => app(SavePurchaseReturnAction::class)->execute($user, $data));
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

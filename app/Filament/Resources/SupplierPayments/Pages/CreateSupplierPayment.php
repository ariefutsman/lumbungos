<?php

declare(strict_types=1);

namespace App\Filament\Resources\SupplierPayments\Pages;

use App\Domain\Purchasing\Actions\SaveSupplierPaymentAction;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\SupplierPayments\SupplierPaymentResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Url;

class CreateSupplierPayment extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = SupplierPaymentResource::class;

    protected static bool $canCreateAnother = false;

    /** Faktur dari tombol "Bayar" di halaman faktur pembelian. */
    #[Url]
    public ?string $invoice = null;

    protected function afterFill(): void
    {
        $invoice = filled($this->invoice) ? PurchaseInvoice::query()->find((int) $this->invoice) : null;

        if ($invoice === null || ! (auth()->user()?->can('view', $invoice) ?? false) || ! $invoice->amount_due->isPositive()) {
            return;
        }

        $this->form->fill([
            ...$this->form->getRawState(),
            'supplier_id' => $invoice->supplier_id,
            'branch_id' => $invoice->branch_id,
            'amount' => $invoice->amount_due->toDecimalString(),
            'allocations' => [[
                'purchase_invoice_id' => $invoice->id,
                'amount' => $invoice->amount_due->toDecimalString(),
            ]],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();

        return $this->runDomainAction(fn () => app(SaveSupplierPaymentAction::class)->execute($user, $data));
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

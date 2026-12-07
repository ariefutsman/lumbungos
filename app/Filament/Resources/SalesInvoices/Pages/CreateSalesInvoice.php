<?php

declare(strict_types=1);

namespace App\Filament\Resources\SalesInvoices\Pages;

use App\Domain\Sales\Actions\SaveSalesInvoiceAction;
use App\Domain\Sales\Enums\SalesInvoiceKind;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\SalesInvoices\SalesInvoiceResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Url;

class CreateSalesInvoice extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = SalesInvoiceResource::class;

    /** Jenis faktur awal dari tautan, mis. tombol "+ Penjualan tunai" di dasbor kasir. */
    #[Url(as: 'jenis')]
    public ?string $prefillKind = null;

    protected function afterFill(): void
    {
        if ($this->prefillKind === SalesInvoiceKind::Cash->value) {
            $this->data['kind'] = SalesInvoiceKind::Cash->value;
        }
    }

    protected static bool $canCreateAnother = false;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();

        return $this->runDomainAction(fn () => app(SaveSalesInvoiceAction::class)->execute($user, $data));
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

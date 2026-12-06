<?php

declare(strict_types=1);

namespace App\Filament\Resources\Receipts\Pages;

use App\Domain\Sales\Actions\SaveReceiptAction;
use App\Domain\Sales\Models\SalesInvoice;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\Receipts\ReceiptResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Url;

class CreateReceipt extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = ReceiptResource::class;

    protected static bool $canCreateAnother = false;

    /** Faktur dari tombol "Terima pembayaran" di halaman faktur. */
    #[Url]
    public ?string $invoice = null;

    protected function afterFill(): void
    {
        $invoice = filled($this->invoice) ? SalesInvoice::query()->find((int) $this->invoice) : null;

        if ($invoice === null || ! (auth()->user()?->can('view', $invoice) ?? false) || ! $invoice->amount_due->isPositive()) {
            return;
        }

        $withholding = $invoice->remainingWithholding();

        $this->form->fill([
            ...$this->form->getRawState(),
            'customer_id' => $invoice->customer_id,
            'branch_id' => $invoice->branch_id,
            'amount' => $invoice->amount_due->minus($withholding)->toDecimalString(),
            'allocations' => [[
                'sales_invoice_id' => $invoice->id,
                'amount' => $invoice->amount_due->toDecimalString(),
                'withholding' => $withholding->isZero() ? null : $withholding->toDecimalString(),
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

        return $this->runDomainAction(fn () => app(SaveReceiptAction::class)->execute($user, $data));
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

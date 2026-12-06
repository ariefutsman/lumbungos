<?php

declare(strict_types=1);

namespace App\Filament\Resources\Concerns;

use App\Domain\CashBank\Actions\SaveCashTransactionAction;
use App\Domain\CashBank\Enums\CashTransactionType;
use App\Domain\CashBank\Models\CashTransaction;
use App\Domain\CashBank\Models\CashTransactionLine;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Halaman buat/ubah transaksi kas: simpan lewat action domain, lalu kembali ke halaman lihat.
 */
trait SavesCashTransaction
{
    use HandlesDomainExceptions;

    abstract protected function cashType(): CashTransactionType;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->runDomainAction(fn () => app(SaveCashTransactionAction::class)->execute($this->cashUser(), $this->cashType(), $data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var CashTransaction $record */
        return $this->runDomainAction(fn () => app(SaveCashTransactionAction::class)->execute($this->cashUser(), $this->cashType(), $data, $record));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var CashTransaction $record */
        $record = $this->getRecord();

        return [
            'date' => $record->date->toDateString(),
            'branch_id' => $record->branch_id,
            'cash_bank_account_id' => $record->cash_bank_account_id,
            'to_branch_id' => $record->to_branch_id,
            'to_cash_bank_account_id' => $record->to_cash_bank_account_id,
            'customer_id' => $record->customer_id,
            'supplier_id' => $record->supplier_id,
            'counterparty' => $record->counterparty,
            'reference' => $record->reference,
            'notes' => $record->notes,
            'prices_include_vat' => $record->prices_include_vat,
            'vat_rate_id' => $record->vat_rate_id,
            'withholding_rate_id' => $record->withholding_rate_id,
            'tax_invoice_number' => $record->getAttribute('tax_invoice_number'),
            'tax_invoice_date' => $record->getAttribute('tax_invoice_date')?->toDateString(),
            'amount' => $record->amount->toDecimalString(),
            'fee' => $record->fee->isZero() ? null : $record->fee->toDecimalString(),
            'lines' => $record->lines()->get()->map(fn (CashTransactionLine $line): array => [
                'account_id' => $line->account_id,
                'description' => $line->description,
                'amount' => $line->amount->toDecimalString(),
                'is_vat_applicable' => $line->is_vat_applicable,
                'is_withholding_applicable' => $line->is_withholding_applicable,
            ])->all(),
        ];
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return __('sales.document.saved');
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return __('sales.document.saved');
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }

    private function cashUser(): User
    {
        /** @var User */
        return auth()->user();
    }
}

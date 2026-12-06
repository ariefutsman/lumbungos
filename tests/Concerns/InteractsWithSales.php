<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Domain\Accounting\Models\Journal;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Inventory\Actions\SaveProductAction;
use App\Domain\Inventory\Models\Product;
use App\Domain\Sales\Actions\PostReceiptAction;
use App\Domain\Sales\Actions\PostSalesInvoiceAction;
use App\Domain\Sales\Actions\PostSalesReturnAction;
use App\Domain\Sales\Actions\SaveCustomerAction;
use App\Domain\Sales\Actions\SaveReceiptAction;
use App\Domain\Sales\Actions\SaveSalesInvoiceAction;
use App\Domain\Sales\Actions\SaveSalesReturnAction;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Tax\DTOs\TaxSettings;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tax\Services\TaxSettingsService;

/**
 * Bantuan test penjualan: pelanggan, produk jasa, PKP, dan dokumen lewat action resmi.
 */
trait InteractsWithSales
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function customer(string $code = 'PLG-01', array $overrides = []): Customer
    {
        return app(SaveCustomerAction::class)->execute(['code' => $code, 'name' => 'Pelanggan '.$code, 'payment_term_days' => 30, ...$overrides]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function serviceProduct(string $sku = 'JASA-01', array $overrides = []): Product
    {
        return app(SaveProductAction::class)->execute([
            'sku' => $sku,
            'name' => 'Jasa '.$sku,
            'type' => 'service',
            'base_unit_id' => $this->unitId('PCS'),
            ...$overrides,
        ]);
    }

    protected function makePkp(bool $pricesIncludeVat = false): void
    {
        app(TaxSettingsService::class)->save(new TaxSettings(
            isPkp: true,
            pricesIncludeVat: $pricesIncludeVat,
            defaultVatRateId: $this->taxRateId('PPN12'),
        ));
    }

    protected function taxRateId(string $code): int
    {
        return (int) TaxRate::query()->where('code', $code)->valueOrFail('id');
    }

    protected function cashBankId(string $accountCode = '1-1101'): int
    {
        return (int) CashBankAccount::query()->whereHas('account', fn ($query) => $query->where('code', $accountCode))->valueOrFail('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function draftInvoice(Customer $customer, array $data): SalesInvoice
    {
        return app(SaveSalesInvoiceAction::class)->execute($this->actor(), [
            'kind' => 'credit',
            'date' => '2026-12-10',
            'customer_id' => $customer->id,
            'warehouse_id' => $this->warehouseId(),
            ...$data,
            'lines' => array_map(fn (array $line): array => ['unit_id' => $this->unitId('PCS'), ...$line], $data['lines'] ?? []),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function invoice(Customer $customer, array $data): SalesInvoice
    {
        return app(PostSalesInvoiceAction::class)->execute($this->actor(), $this->draftInvoice($customer, $data));
    }

    /**
     * @param  list<array{0: SalesInvoice, 1: string, 2?: string}>  $allocations  [faktur, nominal, PPh dipotong]
     */
    protected function receive(Customer $customer, string $date, string $amount, array $allocations, string $cashAccount = '1-1101'): Payment
    {
        $draft = app(SaveReceiptAction::class)->execute($this->actor(), [
            'date' => $date,
            'branch_id' => $this->branchId(),
            'customer_id' => $customer->id,
            'cash_bank_account_id' => $this->cashBankId($cashAccount),
            'amount' => $amount,
            'allocations' => array_map(fn (array $row): array => [
                'sales_invoice_id' => $row[0]->id,
                'amount' => $row[1],
                'withholding' => $row[2] ?? '0',
            ], $allocations),
        ]);

        return app(PostReceiptAction::class)->execute($this->actor(), $draft);
    }

    /**
     * @param  array<int, string>  $quantities  sales_invoice_line_id => qty
     */
    protected function salesReturn(SalesInvoice $invoice, string $date, array $quantities): SalesReturn
    {
        $draft = app(SaveSalesReturnAction::class)->execute($this->actor(), [
            'sales_invoice_id' => $invoice->id,
            'date' => $date,
            'lines' => collect($quantities)->map(fn (string $qty, int $lineId): array => ['sales_invoice_line_id' => $lineId, 'quantity' => $qty])->values()->all(),
        ]);

        return app(PostSalesReturnAction::class)->execute($this->actor(), $draft);
    }

    /**
     * Baris jurnal ringkas: [kode akun, debit, kredit].
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    protected function journalRows(?Journal $journal): array
    {
        return $journal?->lines()->with('account')->orderBy('id')->get()
            ->map(fn ($line): array => [$line->account->code, $line->debit->toDecimalString(), $line->credit->toDecimalString()])
            ->all() ?? [];
    }
}

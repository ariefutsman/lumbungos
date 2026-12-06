<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Domain\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Domain\Purchasing\Actions\PostPurchaseReturnAction;
use App\Domain\Purchasing\Actions\PostSupplierPaymentAction;
use App\Domain\Purchasing\Actions\SavePurchaseInvoiceAction;
use App\Domain\Purchasing\Actions\SavePurchaseReturnAction;
use App\Domain\Purchasing\Actions\SaveSupplierAction;
use App\Domain\Purchasing\Actions\SaveSupplierPaymentAction;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierPayment;

/**
 * Bantuan test pembelian: supplier dan dokumen lewat action resmi.
 */
trait InteractsWithPurchasing
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function supplier(string $code = 'SUP-01', array $overrides = []): Supplier
    {
        return app(SaveSupplierAction::class)->execute(['code' => $code, 'name' => 'Supplier '.$code, 'payment_term_days' => 30, ...$overrides]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function draftBill(Supplier $supplier, array $data): PurchaseInvoice
    {
        return app(SavePurchaseInvoiceAction::class)->execute($this->actor(), [
            'kind' => 'credit',
            'date' => '2026-12-01',
            'supplier_id' => $supplier->id,
            'warehouse_id' => $this->warehouseId(),
            ...$data,
            'lines' => array_map(fn (array $line): array => ['unit_id' => $this->unitId('PCS'), ...$line], $data['lines'] ?? []),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function bill(Supplier $supplier, array $data): PurchaseInvoice
    {
        return app(PostPurchaseInvoiceAction::class)->execute($this->actor(), $this->draftBill($supplier, $data));
    }

    /**
     * @param  list<array{0: PurchaseInvoice, 1: string}>  $allocations  [faktur, nominal]
     */
    protected function pay(Supplier $supplier, string $date, string $amount, array $allocations, string $cashAccount = '1-1101'): SupplierPayment
    {
        $draft = app(SaveSupplierPaymentAction::class)->execute($this->actor(), [
            'date' => $date,
            'branch_id' => $this->branchId(),
            'supplier_id' => $supplier->id,
            'cash_bank_account_id' => $this->cashBankId($cashAccount),
            'amount' => $amount,
            'allocations' => array_map(fn (array $row): array => ['purchase_invoice_id' => $row[0]->id, 'amount' => $row[1]], $allocations),
        ]);

        return app(PostSupplierPaymentAction::class)->execute($this->actor(), $draft);
    }

    /**
     * @param  array<int, string>  $quantities  purchase_invoice_line_id => qty
     */
    protected function purchaseReturn(PurchaseInvoice $invoice, string $date, array $quantities): PurchaseReturn
    {
        $draft = app(SavePurchaseReturnAction::class)->execute($this->actor(), [
            'purchase_invoice_id' => $invoice->id,
            'date' => $date,
            'lines' => collect($quantities)->map(fn (string $qty, int $lineId): array => ['purchase_invoice_line_id' => $lineId, 'quantity' => $qty])->values()->all(),
        ]);

        return app(PostPurchaseReturnAction::class)->execute($this->actor(), $draft);
    }
}

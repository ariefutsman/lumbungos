<?php

declare(strict_types=1);

namespace App\Domain\Shared\Services;

use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Inventory\Models\Product;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Sales\Models\Customer;
use App\Domain\Tax\Models\TaxRate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Apakah data master sudah dirujuk transaksi (D-086): dokumen draft/posted, baris jurnal (partner), atau mutasi stok.
 * Data yang sudah dipakai tidak boleh dihapus; cukup dinonaktifkan.
 */
final class MasterUsageService
{
    /**
     * Tabel & kolom yang merujuk tiap jenis master data.
     *
     * @var array<class-string<Model>, list<array{0: string, 1: string}>>
     */
    private const REFERENCES = [
        Customer::class => [
            ['sales_invoices', 'customer_id'],
            ['sales_returns', 'customer_id'],
            ['payments', 'customer_id'],
            ['cash_transactions', 'customer_id'],
        ],
        Supplier::class => [
            ['purchase_invoices', 'supplier_id'],
            ['purchase_returns', 'supplier_id'],
            ['payments', 'supplier_id'],
            ['cash_transactions', 'supplier_id'],
        ],
        Product::class => [
            ['stock_movements', 'product_id'],
            ['stock_adjustment_lines', 'product_id'],
            ['stock_transfer_lines', 'product_id'],
            ['stock_opname_lines', 'product_id'],
            ['sales_invoice_lines', 'product_id'],
            ['sales_return_lines', 'product_id'],
            ['purchase_invoice_lines', 'product_id'],
            ['purchase_return_lines', 'product_id'],
        ],
        TaxRate::class => [
            ['sales_invoices', 'vat_rate_id'],
            ['sales_invoices', 'withholding_rate_id'],
            ['purchase_invoices', 'vat_rate_id'],
            ['purchase_invoices', 'withholding_rate_id'],
            ['cash_transactions', 'vat_rate_id'],
            ['cash_transactions', 'withholding_rate_id'],
            ['document_taxes', 'tax_rate_id'],
        ],
        CashBankAccount::class => [
            ['sales_invoices', 'cash_bank_account_id'],
            ['payments', 'cash_bank_account_id'],
            ['cash_transactions', 'cash_bank_account_id'],
            ['cash_transactions', 'to_cash_bank_account_id'],
        ],
    ];

    public function isUsed(Customer|Supplier|Product|TaxRate|CashBankAccount $model): bool
    {
        foreach (self::REFERENCES[$model::class] as [$table, $column]) {
            if (DB::table($table)->where($column, $model->getKey())->exists()) {
                return true;
            }
        }

        if ($model instanceof Customer || $model instanceof Supplier) {
            return DB::table('journal_lines')
                ->where('partner_type', $model->getMorphClass())
                ->where('partner_id', $model->getKey())
                ->exists();
        }

        return false;
    }
}

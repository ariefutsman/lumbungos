<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 12: indeks untuk foreign key yang dipakai memuat baris dokumen/relasi (PostgreSQL tidak membuat indeks
 * FK otomatis) dan untuk filter daftar yang sering dipakai (jatuh tempo, per pelanggan/supplier). D-109.
 */
return new class extends Migration
{
    /**
     * Tabel → daftar indeks (kolom).
     *
     * @var array<string, list<list<string>>>
     */
    private const INDEXES = [
        'journal_lines' => [['journal_id']],
        'journals' => [['reversed_journal_id'], ['period_id']],
        'sales_invoice_lines' => [['sales_invoice_id'], ['product_id']],
        'purchase_invoice_lines' => [['purchase_invoice_id'], ['product_id']],
        'sales_return_lines' => [['sales_return_id'], ['sales_invoice_line_id']],
        'purchase_return_lines' => [['purchase_return_id'], ['purchase_invoice_line_id']],
        'sales_returns' => [['sales_invoice_id']],
        'purchase_returns' => [['purchase_invoice_id']],
        'sales_invoices' => [['company_id', 'status', 'due_date']],
        'purchase_invoices' => [['company_id', 'status', 'due_date']],
        'payments' => [['company_id', 'customer_id'], ['company_id', 'supplier_id']],
        'payment_allocations' => [['payment_id']],
        'cash_transaction_lines' => [['cash_transaction_id']],
        'stock_adjustment_lines' => [['stock_adjustment_id']],
        'stock_transfer_lines' => [['stock_transfer_id']],
        'stock_opname_lines' => [['stock_opname_id']],
        'stock_movements' => [['paired_movement_id']],
        'bank_statement_lines' => [['bank_statement_id']],
        'accounts' => [['parent_id']],
        'warehouses' => [['branch_id']],
        'branch_user' => [['user_id']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes): void {
                foreach ($indexes as $columns) {
                    $blueprint->index($columns);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes): void {
                foreach ($indexes as $columns) {
                    $blueprint->dropIndex($columns);
                }
            });
        }
    }
};

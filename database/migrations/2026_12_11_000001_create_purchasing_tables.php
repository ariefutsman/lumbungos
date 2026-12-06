<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pembelian & utang (PRD 7.3, 7.7): faktur pembelian (kredit, saldo awal), retur pembelian,
 * pembayaran ke supplier (tabel `payments` bersama), dan alokasi uang muka pembelian.
 */
return new class extends Migration
{
    public function up(): void
    {
        $posting = function (Blueprint $table): void {
            $table->string('status', 10)->default('draft');
            $table->foreignId('journal_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        };

        Schema::create('purchase_invoices', function (Blueprint $table) use ($posting): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 50)->nullable();
            $table->string('kind', 10);
            $table->date('date');
            $table->date('due_date');
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->integer('payment_term_days')->default(0);
            $table->boolean('prices_include_vat')->default(false);
            $table->foreignId('vat_rate_id')->nullable()->constrained('tax_rates')->restrictOnDelete();
            $table->foreignId('withholding_rate_id')->nullable()->constrained('tax_rates')->restrictOnDelete();
            // Nomor faktur dari supplier.
            $table->string('reference', 100)->nullable();
            $table->string('tax_invoice_number', 50)->nullable();
            $table->date('tax_invoice_date')->nullable();
            $table->text('notes')->nullable();
            $table->decimal('subtotal', 20, 2)->default(0);
            $table->decimal('line_discount', 20, 2)->default(0);
            $table->decimal('document_discount', 20, 2)->default(0);
            $table->decimal('dpp', 20, 2)->default(0);
            $table->decimal('vat_base', 20, 2)->default(0);
            $table->decimal('vat', 20, 2)->default(0);
            // PPN dimasukkan ke harga pokok/beban bila perusahaan tidak PKP (PRD 9.1).
            $table->boolean('vat_capitalized')->default(false);
            $table->decimal('withholding_base', 20, 2)->default(0);
            $table->decimal('withholding', 20, 2)->default(0);
            // Biaya tambahan (ongkir) dari supplier yang sama, dialokasikan ke baris.
            $table->decimal('additional_cost', 20, 2)->default(0);
            // Total tagihan = DPP + PPN + biaya tambahan; utang = total − PPh dipotong.
            $table->decimal('total', 20, 2)->default(0);
            $table->decimal('payable', 20, 2)->default(0);
            $table->decimal('amount_paid', 20, 2)->default(0);
            $table->decimal('amount_returned', 20, 2)->default(0);
            $table->decimal('amount_due', 20, 2)->default(0);
            $table->string('payment_status', 10)->default('unpaid');
            $posting($table);

            $table->index(['company_id', 'date']);
            $table->index(['company_id', 'supplier_id', 'status']);
        });

        Schema::create('purchase_invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_invoice_id')->constrained()->cascadeOnDelete();
            $table->integer('line_no');
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 20, 4);
            $table->decimal('ratio', 20, 4);
            $table->decimal('base_quantity', 20, 4);
            $table->decimal('unit_price', 20, 2);
            $table->decimal('discount_percent', 9, 4)->nullable();
            $table->decimal('discount', 20, 2)->default(0);
            $table->decimal('amount', 20, 2);
            $table->boolean('is_vat_applicable')->default(true);
            $table->boolean('is_withholding_applicable')->default(false);
            $table->decimal('dpp', 20, 2)->default(0);
            $table->decimal('vat_base', 20, 2)->default(0);
            $table->decimal('vat', 20, 2)->default(0);
            $table->decimal('withholding_base', 20, 2)->default(0);
            $table->decimal('withholding', 20, 2)->default(0);
            $table->decimal('additional_cost', 20, 2)->default(0);
            // Nilai yang didebit ke persediaan/beban = DPP + biaya tambahan (+ PPN bila dikapitalisasi).
            $table->decimal('cost_amount', 20, 2)->default(0);
            $table->foreignId('debit_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->decimal('returned_quantity', 20, 4)->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_returns', function (Blueprint $table) use ($posting): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 50)->nullable();
            $table->date('date');
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_invoice_id')->constrained()->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->decimal('dpp', 20, 2)->default(0);
            $table->decimal('vat', 20, 2)->default(0);
            $table->decimal('total', 20, 2)->default(0);
            // Nilai retur mengurangi utang faktur asal; kelebihannya menjadi uang muka pembelian.
            $table->decimal('debited_to_invoice', 20, 2)->default(0);
            $table->decimal('debited_to_deposit', 20, 2)->default(0);
            $table->decimal('deposit_remaining', 20, 2)->default(0);
            $posting($table);

            $table->index(['company_id', 'date']);
        });

        Schema::create('purchase_return_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_invoice_line_id')->constrained()->restrictOnDelete();
            $table->integer('line_no');
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 20, 4);
            $table->decimal('ratio', 20, 4);
            $table->decimal('base_quantity', 20, 4);
            $table->decimal('unit_price', 20, 2);
            $table->decimal('dpp', 20, 2)->default(0);
            $table->decimal('vat', 20, 2)->default(0);
            // Nilai yang dikreditkan dari persediaan/beban: biaya rata-rata (stok) atau nilai beli (non-stok).
            $table->decimal('cost_amount', 20, 2)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        foreach (['purchase_invoices', 'purchase_returns'] as $table) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_status_check CHECK (status IN ('draft', 'posted'))");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_posted_check CHECK (status = 'draft' OR (number IS NOT NULL AND posted_at IS NOT NULL))");
            DB::statement("CREATE UNIQUE INDEX {$table}_company_id_number_unique ON {$table} (company_id, number) WHERE number IS NOT NULL");
        }

        DB::statement("ALTER TABLE purchase_invoices ADD CONSTRAINT purchase_invoices_kind_check CHECK (kind IN ('credit', 'opening'))");
        DB::statement("ALTER TABLE purchase_invoices ADD CONSTRAINT purchase_invoices_payment_status_check CHECK (payment_status IN ('unpaid', 'partial', 'paid'))");
        DB::statement('ALTER TABLE purchase_invoices ADD CONSTRAINT purchase_invoices_amounts_check CHECK (total >= 0 AND payable >= 0 AND additional_cost >= 0 AND amount_paid >= 0 AND amount_returned >= 0 AND amount_due >= 0 AND due_date >= date)');
        DB::statement('ALTER TABLE purchase_invoice_lines ADD CONSTRAINT purchase_invoice_lines_check CHECK (quantity > 0 AND ratio > 0 AND base_quantity > 0 AND unit_price >= 0 AND discount >= 0 AND additional_cost >= 0 AND returned_quantity >= 0 AND returned_quantity <= base_quantity)');
        DB::statement('ALTER TABLE purchase_return_lines ADD CONSTRAINT purchase_return_lines_check CHECK (quantity > 0 AND ratio > 0 AND base_quantity > 0)');
        DB::statement('ALTER TABLE purchase_returns ADD CONSTRAINT purchase_returns_amounts_check CHECK (debited_to_invoice >= 0 AND debited_to_deposit >= 0 AND deposit_remaining >= 0 AND deposit_remaining <= debited_to_deposit)');

        // Pembayaran ke supplier memakai tabel payments yang sama dengan penerimaan pelanggan.
        Schema::table('payments', function (Blueprint $table): void {
            $table->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete();
        });
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_partner_check CHECK ((type = 'receive' AND customer_id IS NOT NULL AND supplier_id IS NULL) OR (type = 'pay' AND supplier_id IS NOT NULL AND customer_id IS NULL))");

        Schema::table('payment_allocations', function (Blueprint $table): void {
            $table->foreignId('purchase_return_id')->nullable()->constrained()->cascadeOnDelete();
        });
        DB::statement('ALTER TABLE payment_allocations DROP CONSTRAINT payment_allocations_check');
        DB::statement("ALTER TABLE payment_allocations ADD CONSTRAINT payment_allocations_check CHECK (kind IN ('payment', 'deposit') AND amount > 0 AND withholding >= 0 AND withholding <= amount AND num_nonnulls(payment_id, sales_return_id, purchase_return_id) = 1)");

        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT stock_movements_type_check');
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_type_check CHECK (type IN ('opening', 'adjustment', 'opname', 'transfer_in', 'transfer_out', 'sale', 'sales_return', 'purchase', 'purchase_return'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT stock_movements_type_check');
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_type_check CHECK (type IN ('opening', 'adjustment', 'opname', 'transfer_in', 'transfer_out', 'sale', 'sales_return'))");

        DB::statement('ALTER TABLE payment_allocations DROP CONSTRAINT payment_allocations_check');
        Schema::table('payment_allocations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('purchase_return_id');
        });
        DB::statement("ALTER TABLE payment_allocations ADD CONSTRAINT payment_allocations_check CHECK (kind IN ('payment', 'deposit') AND amount > 0 AND withholding >= 0 AND withholding <= amount AND (payment_id IS NOT NULL OR sales_return_id IS NOT NULL))");

        DB::statement('ALTER TABLE payments DROP CONSTRAINT payments_partner_check');
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('supplier_id');
        });

        Schema::dropIfExists('purchase_return_lines');
        Schema::dropIfExists('purchase_returns');
        Schema::dropIfExists('purchase_invoice_lines');
        Schema::dropIfExists('purchase_invoices');
    }
};

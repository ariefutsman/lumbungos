<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Penjualan & piutang (PRD 7.2, 7.7): faktur (kredit, tunai, saldo awal), retur, penerimaan pembayaran,
 * alokasi pembayaran/uang muka, dan rincian pajak per dokumen.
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

        $totals = function (Blueprint $table): void {
            $table->decimal('subtotal', 20, 2)->default(0);
            $table->decimal('line_discount', 20, 2)->default(0);
            $table->decimal('document_discount', 20, 2)->default(0);
            $table->decimal('dpp', 20, 2)->default(0);
            $table->decimal('vat_base', 20, 2)->default(0);
            $table->decimal('vat', 20, 2)->default(0);
            $table->decimal('withholding_base', 20, 2)->default(0);
            $table->decimal('withholding', 20, 2)->default(0);
            $table->decimal('total', 20, 2)->default(0);
        };

        Schema::create('sales_invoices', function (Blueprint $table) use ($posting, $totals): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 50)->nullable();
            $table->string('kind', 10);
            $table->date('date');
            $table->date('due_date');
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->integer('payment_term_days')->default(0);
            $table->foreignId('cash_bank_account_id')->nullable()->constrained()->restrictOnDelete();
            $table->boolean('prices_include_vat')->default(false);
            $table->foreignId('vat_rate_id')->nullable()->constrained('tax_rates')->restrictOnDelete();
            $table->foreignId('withholding_rate_id')->nullable()->constrained('tax_rates')->restrictOnDelete();
            $table->string('reference', 100)->nullable();
            $table->string('tax_invoice_number', 50)->nullable();
            $table->date('tax_invoice_date')->nullable();
            $table->text('notes')->nullable();
            $totals($table);
            // Piutang: sisa = total − dibayar (termasuk PPh dipotong & uang muka) − dikreditkan retur.
            $table->decimal('amount_paid', 20, 2)->default(0);
            $table->decimal('amount_returned', 20, 2)->default(0);
            $table->decimal('amount_due', 20, 2)->default(0);
            $table->string('payment_status', 10)->default('unpaid');
            $posting($table);

            $table->index(['company_id', 'date']);
            $table->index(['company_id', 'customer_id', 'status']);
        });

        Schema::create('sales_invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_invoice_id')->constrained()->cascadeOnDelete();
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
            $table->foreignId('revenue_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->decimal('cogs_amount', 20, 2)->nullable();
            $table->decimal('returned_quantity', 20, 4)->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('sales_returns', function (Blueprint $table) use ($posting, $totals): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 50)->nullable();
            $table->date('date');
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('sales_invoice_id')->constrained()->restrictOnDelete();
            $table->text('notes')->nullable();
            $totals($table);
            // Nilai retur mengurangi piutang faktur asal; kelebihannya menjadi uang muka pelanggan (D-061).
            $table->decimal('credited_to_invoice', 20, 2)->default(0);
            $table->decimal('credited_to_deposit', 20, 2)->default(0);
            $table->decimal('deposit_remaining', 20, 2)->default(0);
            $posting($table);

            $table->index(['company_id', 'date']);
        });

        Schema::create('sales_return_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_invoice_line_id')->constrained()->restrictOnDelete();
            $table->integer('line_no');
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 20, 4);
            $table->decimal('ratio', 20, 4);
            $table->decimal('base_quantity', 20, 4);
            $table->decimal('unit_price', 20, 2);
            $table->decimal('dpp', 20, 2)->default(0);
            $table->decimal('vat', 20, 2)->default(0);
            $table->decimal('cogs_amount', 20, 2)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) use ($posting): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->string('number', 50)->nullable();
            $table->date('date');
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('cash_bank_account_id')->constrained()->restrictOnDelete();
            // Uang yang diterima/dibayar lewat kas/bank.
            $table->decimal('amount', 20, 2);
            $table->decimal('withholding_total', 20, 2)->default(0);
            $table->decimal('allocated_total', 20, 2)->default(0);
            // Kelebihan pembayaran menjadi uang muka; sisa yang belum dialokasikan ke faktur.
            $table->decimal('deposit_amount', 20, 2)->default(0);
            $table->decimal('deposit_remaining', 20, 2)->default(0);
            $table->string('reference', 100)->nullable();
            $table->text('notes')->nullable();
            $posting($table);

            $table->index(['company_id', 'type', 'date']);
        });

        Schema::create('payment_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // Sumber: penerimaan pembayaran, atau uang muka dari retur (D-059, D-061).
            $table->foreignId('payment_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('sales_return_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->morphs('invoice');
            $table->date('date');
            // Piutang yang dilunasi (termasuk PPh dipotong).
            $table->decimal('amount', 20, 2);
            $table->decimal('withholding', 20, 2)->default(0);
            $table->foreignId('journal_id')->nullable()->constrained()->restrictOnDelete();
            $table->boolean('is_posted')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('document_taxes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->morphs('taxable');
            $table->foreignId('tax_rate_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->decimal('base', 20, 2);
            $table->decimal('amount', 20, 2);
            $table->timestamps();
        });

        foreach (['sales_invoices', 'sales_returns', 'payments'] as $table) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_status_check CHECK (status IN ('draft', 'posted'))");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_posted_check CHECK (status = 'draft' OR (number IS NOT NULL AND posted_at IS NOT NULL))");
            DB::statement("CREATE UNIQUE INDEX {$table}_company_id_number_unique ON {$table} (company_id, number) WHERE number IS NOT NULL");
        }

        DB::statement("ALTER TABLE sales_invoices ADD CONSTRAINT sales_invoices_kind_check CHECK (kind IN ('credit', 'cash', 'opening'))");
        DB::statement("ALTER TABLE sales_invoices ADD CONSTRAINT sales_invoices_payment_status_check CHECK (payment_status IN ('unpaid', 'partial', 'paid'))");
        DB::statement('ALTER TABLE sales_invoices ADD CONSTRAINT sales_invoices_amounts_check CHECK (total >= 0 AND amount_paid >= 0 AND amount_returned >= 0 AND amount_due >= 0 AND due_date >= date)');
        DB::statement("ALTER TABLE sales_invoices ADD CONSTRAINT sales_invoices_cash_check CHECK (kind <> 'cash' OR cash_bank_account_id IS NOT NULL)");
        DB::statement('ALTER TABLE sales_invoice_lines ADD CONSTRAINT sales_invoice_lines_check CHECK (quantity > 0 AND ratio > 0 AND base_quantity > 0 AND unit_price >= 0 AND discount >= 0 AND returned_quantity >= 0 AND returned_quantity <= base_quantity)');
        DB::statement('ALTER TABLE sales_return_lines ADD CONSTRAINT sales_return_lines_check CHECK (quantity > 0 AND ratio > 0 AND base_quantity > 0)');
        DB::statement('ALTER TABLE sales_returns ADD CONSTRAINT sales_returns_amounts_check CHECK (credited_to_invoice >= 0 AND credited_to_deposit >= 0 AND deposit_remaining >= 0 AND deposit_remaining <= credited_to_deposit)');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_type_check CHECK (type IN ('receive', 'pay'))");
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amounts_check CHECK (amount >= 0 AND withholding_total >= 0 AND allocated_total >= 0 AND deposit_amount >= 0 AND deposit_remaining >= 0 AND deposit_remaining <= deposit_amount)');
        DB::statement("ALTER TABLE payment_allocations ADD CONSTRAINT payment_allocations_check CHECK (kind IN ('payment', 'deposit') AND amount > 0 AND withholding >= 0 AND withholding <= amount AND (payment_id IS NOT NULL OR sales_return_id IS NOT NULL))");
        DB::statement('CREATE INDEX payment_allocations_invoice_index ON payment_allocations (company_id, invoice_type, invoice_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('document_taxes');
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('sales_return_lines');
        Schema::dropIfExists('sales_returns');
        Schema::dropIfExists('sales_invoice_lines');
        Schema::dropIfExists('sales_invoices');
    }
};

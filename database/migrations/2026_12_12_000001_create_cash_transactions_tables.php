<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kas & bank (PRD 7.4): kas masuk, kas keluar (multi-baris, PPN Masukan & potong PPh), transfer kas/bank,
 * serta pengembalian uang muka pelanggan/supplier secara tunai (D-085).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 50)->nullable();
            $table->string('type', 10);
            $table->date('date');
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            // Rekening kas/bank: penerima (kas masuk), pembayar (kas keluar), atau asal (transfer).
            $table->foreignId('cash_bank_account_id')->constrained()->restrictOnDelete();
            // Transfer: rekening & cabang tujuan.
            $table->foreignId('to_branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->foreignId('to_cash_bank_account_id')->nullable()->constrained('cash_bank_accounts')->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete();
            // "Diterima dari" / "Dibayar ke" bila tanpa pelanggan/supplier.
            $table->string('counterparty', 150)->nullable();
            $table->string('reference', 100)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('prices_include_vat')->default(false);
            $table->foreignId('vat_rate_id')->nullable()->constrained('tax_rates')->restrictOnDelete();
            $table->foreignId('withholding_rate_id')->nullable()->constrained('tax_rates')->restrictOnDelete();
            $table->string('tax_invoice_number', 50)->nullable();
            $table->date('tax_invoice_date')->nullable();
            $table->decimal('subtotal', 20, 2)->default(0);
            $table->decimal('dpp', 20, 2)->default(0);
            $table->decimal('vat_base', 20, 2)->default(0);
            $table->decimal('vat', 20, 2)->default(0);
            $table->boolean('vat_capitalized')->default(false);
            $table->decimal('withholding_base', 20, 2)->default(0);
            $table->decimal('withholding', 20, 2)->default(0);
            // Biaya administrasi bank pada transfer, dibebankan ke rekening asal.
            $table->decimal('fee', 20, 2)->default(0);
            // Uang yang berpindah: diterima (masuk), dibayar = DPP + PPN − PPh (keluar), atau ditransfer.
            $table->decimal('amount', 20, 2)->default(0);
            // Pengembalian uang muka: dokumen sumber (penerimaan, retur penjualan, pembayaran supplier, retur pembelian).
            $table->nullableMorphs('source');
            $table->string('status', 10)->default('draft');
            $table->foreignId('journal_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'type', 'date']);
            $table->index(['company_id', 'cash_bank_account_id']);
        });

        Schema::create('cash_transaction_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_transaction_id')->constrained()->cascadeOnDelete();
            $table->integer('line_no');
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->string('description', 255)->nullable();
            $table->decimal('amount', 20, 2);
            $table->boolean('is_vat_applicable')->default(false);
            $table->boolean('is_withholding_applicable')->default(false);
            $table->decimal('dpp', 20, 2)->default(0);
            $table->decimal('vat_base', 20, 2)->default(0);
            $table->decimal('vat', 20, 2)->default(0);
            $table->decimal('withholding_base', 20, 2)->default(0);
            $table->decimal('withholding', 20, 2)->default(0);
            // Nilai yang didebit/dikredit ke akun baris = DPP (+ PPN bila dikapitalisasi).
            $table->decimal('cost_amount', 20, 2)->default(0);
            $table->timestamps();
        });

        DB::statement("ALTER TABLE cash_transactions ADD CONSTRAINT cash_transactions_type_check CHECK (type IN ('in', 'out', 'transfer'))");
        DB::statement("ALTER TABLE cash_transactions ADD CONSTRAINT cash_transactions_status_check CHECK (status IN ('draft', 'posted'))");
        DB::statement("ALTER TABLE cash_transactions ADD CONSTRAINT cash_transactions_posted_check CHECK (status = 'draft' OR (number IS NOT NULL AND posted_at IS NOT NULL))");
        DB::statement('ALTER TABLE cash_transactions ADD CONSTRAINT cash_transactions_amounts_check CHECK (amount >= 0 AND fee >= 0 AND dpp >= 0 AND vat >= 0 AND withholding >= 0)');
        DB::statement("ALTER TABLE cash_transactions ADD CONSTRAINT cash_transactions_transfer_check CHECK ((type = 'transfer') = (to_cash_bank_account_id IS NOT NULL AND to_branch_id IS NOT NULL) AND (type = 'transfer' OR fee = 0) AND (to_cash_bank_account_id IS NULL OR to_cash_bank_account_id <> cash_bank_account_id))");
        DB::statement('ALTER TABLE cash_transactions ADD CONSTRAINT cash_transactions_partner_check CHECK (customer_id IS NULL OR supplier_id IS NULL)');
        DB::statement('CREATE UNIQUE INDEX cash_transactions_company_id_number_unique ON cash_transactions (company_id, number) WHERE number IS NOT NULL');
        DB::statement('ALTER TABLE cash_transaction_lines ADD CONSTRAINT cash_transaction_lines_amounts_check CHECK (amount > 0 AND dpp >= 0 AND vat >= 0 AND withholding >= 0 AND cost_amount >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_transaction_lines');
        Schema::dropIfExists('cash_transactions');
    }
};

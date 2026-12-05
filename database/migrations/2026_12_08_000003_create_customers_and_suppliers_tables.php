<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pelanggan dan supplier (PRD 7.1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name', 200);
            $table->string('npwp', 30)->nullable();
            $table->string('nik', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            // Kosong = tanpa batas kredit.
            $table->decimal('credit_limit', 20, 2)->nullable();
            $table->integer('payment_term_days')->default(0);
            $table->boolean('is_pkp')->default(false);
            $table->foreignId('receivable_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        DB::statement('ALTER TABLE customers ADD CONSTRAINT customers_terms_check CHECK (payment_term_days >= 0 AND (credit_limit IS NULL OR credit_limit >= 0))');
        DB::statement('CREATE UNIQUE INDEX customers_company_id_code_unique ON customers (company_id, code) WHERE deleted_at IS NULL');

        Schema::create('suppliers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name', 200);
            $table->string('npwp', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('contact_person', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->integer('payment_term_days')->default(0);
            $table->boolean('is_pkp')->default(false);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        DB::statement('ALTER TABLE suppliers ADD CONSTRAINT suppliers_terms_check CHECK (payment_term_days >= 0)');
        DB::statement('CREATE UNIQUE INDEX suppliers_company_id_code_unique ON suppliers (company_id, code) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('customers');
    }
};

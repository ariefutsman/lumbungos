<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Impor mutasi bank & rekonsiliasi (PRD 10.2, D-094 s.d. D-096).
 *
 * - Nominal mutasi disimpan sebagai `amount_in` (uang masuk ke rekening) dan `amount_out` (uang keluar), DECIMAL(20,2).
 * - Duplikat dicegah index unik (rekening, hash).
 * - Satu baris jurnal hanya boleh dicocokkan ke satu baris mutasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_import_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('bank', 20)->nullable();
            // Mapping kolom & format: header_rows, date_column, date_format, description_columns, amount_mode, kolom nominal, saldo, pemisah.
            $table->jsonb('settings');
            $table->boolean('is_preset')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });

        Schema::create('bank_statements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_bank_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('bank_import_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->string('file_name', 255);
            $table->string('file_path', 500);
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->integer('lines_count')->default(0);
            $table->integer('duplicates_count')->default(0);
            $table->integer('matched_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'cash_bank_account_id']);
        });

        Schema::create('bank_statement_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bank_statement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_bank_account_id')->constrained()->restrictOnDelete();
            $table->integer('row_number');
            $table->date('date');
            $table->string('description', 500);
            $table->decimal('amount_in', 20, 2)->default(0);
            $table->decimal('amount_out', 20, 2)->default(0);
            $table->decimal('balance', 20, 2)->nullable();
            $table->char('hash', 64);
            $table->string('status', 10)->default('unmatched');
            $table->foreignId('journal_line_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->nullableMorphs('source');
            $table->foreignId('matched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('matched_at')->nullable();
            $table->timestamps();

            $table->unique(['cash_bank_account_id', 'hash']);
            $table->index(['company_id', 'cash_bank_account_id', 'date']);
        });

        DB::statement("ALTER TABLE bank_statement_lines ADD CONSTRAINT bank_statement_lines_status_check CHECK (status IN ('unmatched', 'matched', 'created', 'ignored'))");
        DB::statement('ALTER TABLE bank_statement_lines ADD CONSTRAINT bank_statement_lines_amount_check CHECK (amount_in >= 0 AND amount_out >= 0 AND (amount_in > 0) <> (amount_out > 0))');
        DB::statement("ALTER TABLE bank_statement_lines ADD CONSTRAINT bank_statement_lines_match_check CHECK ((status IN ('matched', 'created')) = (journal_line_id IS NOT NULL))");

        Schema::create('bank_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('keyword', 100);
            $table->string('direction', 3)->default('any');
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->integer('priority')->default(100);
            $table->boolean('is_active')->default(true);
            $table->string('notes', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE bank_rules ADD CONSTRAINT bank_rules_direction_check CHECK (direction IN ('in', 'out', 'any'))");

        Schema::create('bank_reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_bank_account_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->decimal('bank_balance', 20, 2);
            $table->decimal('book_balance', 20, 2);
            $table->decimal('bank_only_in', 20, 2)->default(0);
            $table->decimal('bank_only_out', 20, 2)->default(0);
            $table->decimal('book_only_in', 20, 2)->default(0);
            $table->decimal('book_only_out', 20, 2)->default(0);
            $table->decimal('difference', 20, 2)->default(0);
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['cash_bank_account_id', 'date']);
        });

        DB::statement('ALTER TABLE bank_reconciliations ADD CONSTRAINT bank_reconciliations_difference_check CHECK (difference = 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_reconciliations');
        Schema::dropIfExists('bank_rules');
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('bank_statements');
        Schema::dropIfExists('bank_import_profiles');
    }
};

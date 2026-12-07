<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat impor Excel (PRD 10.1, D-092): jenis, file, jumlah baris, sukses, gagal, user, waktu, dan error per baris & kolom.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('status', 15)->default('validated');
            $table->string('file_name', 255);
            $table->string('file_path', 500);
            $table->jsonb('options')->nullable();
            $table->integer('total_rows')->default(0);
            $table->integer('valid_rows')->default(0);
            $table->integer('success_rows')->default(0);
            $table->integer('failed_rows')->default(0);
            // Daftar error: [{row, column, message}] dari pratinjau atau proses.
            $table->jsonb('errors')->nullable();
            $table->string('error_file_path', 500)->nullable();
            $table->text('failure')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'created_at']);
        });

        DB::statement("ALTER TABLE import_batches ADD CONSTRAINT import_batches_type_check CHECK (type IN ('accounts', 'customers', 'suppliers', 'products', 'opening_balances', 'opening_receivables', 'opening_payables', 'opening_stock', 'journals'))");
        DB::statement("ALTER TABLE import_batches ADD CONSTRAINT import_batches_status_check CHECK (status IN ('validated', 'queued', 'processing', 'completed', 'failed'))");
        DB::statement('ALTER TABLE import_batches ADD CONSTRAINT import_batches_rows_check CHECK (total_rows >= 0 AND valid_rows >= 0 AND success_rows >= 0 AND failed_rows >= 0 AND valid_rows <= total_rows)');
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batches');
    }
};

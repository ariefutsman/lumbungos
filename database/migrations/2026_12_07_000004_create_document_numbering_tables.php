<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Format dan urutan penomoran dokumen (PRD 6.4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_number_formats', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('doc_type', 10);
            $table->string('format', 100);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'doc_type']);
        });

        Schema::create('document_sequences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // NULL bila format tidak memakai {BRANCH}: satu urutan untuk semua cabang.
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('doc_type', 10);
            // 0 bila format tidak di-reset tahunan/bulanan.
            $table->smallInteger('year')->default(0);
            $table->smallInteger('month')->default(0);
            $table->integer('last_number')->default(0);
            $table->timestamps();
        });

        // PostgreSQL 15+: NULL di branch_id dianggap sama, jadi urutan tanpa cabang tetap unik.
        DB::statement('CREATE UNIQUE INDEX document_sequences_scope_unique ON document_sequences (company_id, branch_id, doc_type, year, month) NULLS NOT DISTINCT');
        DB::statement('ALTER TABLE document_sequences ADD CONSTRAINT document_sequences_last_number_check CHECK (last_number >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
        Schema::dropIfExists('document_number_formats');
    }
};

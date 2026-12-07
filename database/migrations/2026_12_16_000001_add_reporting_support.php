<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Laporan & dasbor (PRD 12, Fase 11):
 * - `accounts.cash_flow_category` untuk Arus Kas metode langsung (kategori diatur di akun lawan, D-100).
 * - `notifications` untuk tautan unduh ekspor laporan besar yang diproses di antrean (PRD 12.4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table): void {
            $table->string('cash_flow_category', 10)->default('operating');
        });

        DB::statement("ALTER TABLE accounts ADD CONSTRAINT accounts_cash_flow_category_check CHECK (cash_flow_category IN ('operating', 'investing', 'financing'))");

        // Bawaan D-100: aset tetap → investasi; ekuitas & utang jangka panjang → pendanaan; lainnya operasi.
        DB::table('accounts')->where('code', 'like', '1-2%')->update(['cash_flow_category' => 'investing']);
        DB::table('accounts')->where(fn ($query) => $query->where('type', 'equity')->orWhere('code', 'like', '2-2%'))->update(['cash_flow_category' => 'financing']);

        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->jsonb('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');

        DB::statement('ALTER TABLE accounts DROP CONSTRAINT accounts_cash_flow_category_check');

        Schema::table('accounts', function (Blueprint $table): void {
            $table->dropColumn('cash_flow_category');
        });
    }
};

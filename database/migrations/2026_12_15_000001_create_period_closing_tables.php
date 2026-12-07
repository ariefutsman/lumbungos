<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tutup buku (PRD 11.2–11.3, Fase 10):
 * - `period_balances`: snapshot saldo per akun per cabang saat periode ditutup.
 * - Jejak buka kembali periode/tahun buku dan tautan jurnal penutup.
 * - Asal jurnal `closing` (jurnal penutup) dan `pph_final_umkm` (jurnal PPh Final UMKM bulanan).
 * - Akun default baru `tax_expense`, `owner_capital`, `owner_drawing` untuk perusahaan yang sudah ada.
 * - Pengaturan akun dasar omzet PPh Final UMKM (bawaan 4-1000 & 4-2000, D-099) untuk perusahaan yang sudah ada.
 */
return new class extends Migration
{
    /** @var array<string, string> */
    private const MAPPINGS = [
        'tax_expense' => '6-7000',
        'owner_capital' => '3-1000',
        'owner_drawing' => '3-2000',
    ];

    public function up(): void
    {
        Schema::create('period_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->decimal('debit', 20, 2)->default(0);
            $table->decimal('credit', 20, 2)->default(0);
            $table->decimal('closing_balance', 20, 2)->default(0);
            $table->timestamps();

            $table->unique(['period_id', 'branch_id', 'account_id']);
            $table->index(['company_id', 'account_id']);
        });

        DB::statement('ALTER TABLE period_balances ADD CONSTRAINT period_balances_amounts_check CHECK (debit >= 0 AND credit >= 0)');

        foreach (['periods', 'fiscal_years'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->timestamp('reopened_at')->nullable();
                $table->foreignId('reopened_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('reopen_reason', 500)->nullable();
            });
        }

        Schema::table('fiscal_years', function (Blueprint $table): void {
            $table->foreignId('closing_journal_id')->nullable()->constrained('journals')->nullOnDelete();
        });

        DB::statement('ALTER TABLE journals DROP CONSTRAINT journals_origin_check');
        DB::statement("ALTER TABLE journals ADD CONSTRAINT journals_origin_check CHECK (origin IN ('manual', 'opening_balance', 'reversal', 'document', 'closing', 'pph_final_umkm'))");

        $this->addMappings();
        $this->addRevenueAccountsSetting();
    }

    public function down(): void
    {
        DB::table('company_settings')->where('key', 'tax.pph_final_umkm_revenue_account_ids')->delete();
        DB::table('account_mappings')->whereIn('key', array_keys(self::MAPPINGS))->delete();

        DB::statement('ALTER TABLE journals DROP CONSTRAINT journals_origin_check');
        DB::statement("ALTER TABLE journals ADD CONSTRAINT journals_origin_check CHECK (origin IN ('manual', 'opening_balance', 'reversal', 'document'))");

        Schema::table('fiscal_years', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('closing_journal_id');
        });

        foreach (['periods', 'fiscal_years'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('reopened_by');
                $table->dropColumn(['reopened_at', 'reopen_reason']);
            });
        }

        Schema::dropIfExists('period_balances');
    }

    private function addMappings(): void
    {
        $now = now();

        DB::table('companies')->orderBy('id')->pluck('id')->each(function (int $companyId) use ($now): void {
            foreach (self::MAPPINGS as $key => $code) {
                $accountId = DB::table('accounts')->where('company_id', $companyId)->where('code', $code)->where('is_header', false)->value('id');
                $exists = DB::table('account_mappings')->where('company_id', $companyId)->where('key', $key)->exists();

                if ($accountId === null || $exists) {
                    continue;
                }

                DB::table('account_mappings')->insert([
                    'company_id' => $companyId,
                    'key' => $key,
                    'account_id' => $accountId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('accounts')->where('id', $accountId)->update(['is_system' => true]);
            }
        });
    }

    private function addRevenueAccountsSetting(): void
    {
        $now = now();

        DB::table('companies')->orderBy('id')->pluck('id')->each(function (int $companyId) use ($now): void {
            if (DB::table('company_settings')->where('company_id', $companyId)->where('key', 'tax.pph_final_umkm_revenue_account_ids')->exists()) {
                return;
            }

            $ids = DB::table('accounts')
                ->where('company_id', $companyId)
                ->whereIn('code', ['4-1000', '4-2000'])
                ->where('is_header', false)
                ->orderBy('code')
                ->pluck('id')
                ->map(fn (mixed $id): int => (int) $id)
                ->all();

            DB::table('company_settings')->insert([
                'company_id' => $companyId,
                'key' => 'tax.pph_final_umkm_revenue_account_ids',
                'value' => json_encode($ids),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }
};

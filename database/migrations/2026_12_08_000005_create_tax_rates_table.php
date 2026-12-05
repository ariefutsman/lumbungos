<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Master tarif pajak per perusahaan (PRD 9.2).
 *
 * Tarif disimpan dalam persen (mis. 12.0000). Pengali DPP disimpan sebagai pecahan agar 11/12 tepat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name', 150);
            $table->string('type', 20);
            $table->decimal('rate', 9, 4);
            $table->integer('dpp_multiplier_numerator')->default(1);
            $table->integer('dpp_multiplier_denominator')->default(1);
            // Kosong = akun default perusahaan sesuai sisi transaksi (D-037).
            $table->foreignId('account_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'type']);
        });

        DB::statement("ALTER TABLE tax_rates ADD CONSTRAINT tax_rates_type_check CHECK (type IN ('vat', 'pph21', 'pph23', 'pph4_2', 'pph_final_umkm'))");
        DB::statement('ALTER TABLE tax_rates ADD CONSTRAINT tax_rates_rate_check CHECK (rate >= 0 AND rate <= 100)');
        DB::statement('ALTER TABLE tax_rates ADD CONSTRAINT tax_rates_multiplier_check CHECK (dpp_multiplier_numerator > 0 AND dpp_multiplier_denominator > 0)');
        DB::statement('ALTER TABLE tax_rates ADD CONSTRAINT tax_rates_validity_check CHECK (valid_until IS NULL OR valid_from IS NULL OR valid_until >= valid_from)');
        DB::statement('CREATE UNIQUE INDEX tax_rates_company_id_code_unique ON tax_rates (company_id, code) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_rates');
    }
};

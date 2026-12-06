<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Akun default beban pembelian non-stok/jasa (D-071): `purchase_expense` → 6-9000 untuk perusahaan yang sudah ada.
 * Perusahaan baru mendapatkannya dari CreateDefaultAccountMappings.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('companies')->orderBy('id')->pluck('id')->each(function (int $companyId) use ($now): void {
            $accountId = DB::table('accounts')->where('company_id', $companyId)->where('code', '6-9000')->value('id');
            $exists = DB::table('account_mappings')->where('company_id', $companyId)->where('key', 'purchase_expense')->exists();

            if ($accountId === null || $exists) {
                return;
            }

            DB::table('account_mappings')->insert([
                'company_id' => $companyId,
                'key' => 'purchase_expense',
                'account_id' => $accountId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('accounts')->where('id', $accountId)->update(['is_system' => true]);
        });
    }

    public function down(): void
    {
        DB::table('account_mappings')->where('key', 'purchase_expense')->delete();
    }
};

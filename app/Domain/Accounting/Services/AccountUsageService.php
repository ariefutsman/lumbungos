<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Models\Account;
use Illuminate\Support\Facades\DB;

/**
 * Apakah akun dirujuk oleh master data (akun override, akun piutang pelanggan, rekening kas/bank, tarif pajak).
 * Akun seperti itu tidak boleh dihapus atau dinonaktifkan.
 */
final class AccountUsageService
{
    /**
     * @var array<string, list<string>>
     */
    private const REFERENCES = [
        'product_categories' => ['sales_account_id', 'inventory_account_id', 'cogs_account_id', 'expense_account_id'],
        'products' => ['sales_account_id', 'inventory_account_id', 'cogs_account_id', 'expense_account_id'],
        'customers' => ['receivable_account_id'],
        'cash_bank_accounts' => ['account_id'],
        'tax_rates' => ['account_id'],
    ];

    /**
     * @param  bool  $includeCashBank  false = abaikan detail rekening kas/bank (rekening boleh dinonaktifkan).
     */
    public function isUsedByMasterData(Account $account, bool $includeCashBank = true): bool
    {
        foreach (self::REFERENCES as $table => $columns) {
            if (! $includeCashBank && $table === 'cash_bank_accounts') {
                continue;
            }

            $used = DB::table($table)
                ->where('company_id', $account->company_id)
                ->whereNull('deleted_at')
                ->where(function ($query) use ($columns, $account): void {
                    foreach ($columns as $column) {
                        $query->orWhere($column, $account->id);
                    }
                })
                ->exists();

            if ($used) {
                return true;
            }
        }

        return false;
    }

    public function isCashBankAccount(Account $account): bool
    {
        return DB::table('cash_bank_accounts')
            ->where('account_id', $account->id)
            ->whereNull('deleted_at')
            ->exists();
    }
}

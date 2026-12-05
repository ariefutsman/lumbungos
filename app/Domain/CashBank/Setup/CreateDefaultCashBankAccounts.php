<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Setup;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Setup\CopyDefaultChartOfAccounts;
use App\Domain\CashBank\Enums\CashBankType;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Tenancy\Contracts\CompanySetupStep;
use App\Domain\Tenancy\Models\Company;
use App\Models\User;

/**
 * Detail rekening untuk akun kas/bank dari template COA (Kas Besar, Kas Kecil, Bank). Idempoten.
 */
final class CreateDefaultCashBankAccounts implements CompanySetupStep
{
    public function run(Company $company, User $owner): void
    {
        foreach (CopyDefaultChartOfAccounts::template() as $row) {
            if ($row['cash_bank_type'] === null) {
                continue;
            }

            $accountId = Account::query()->where('code', $row['code'])->where('is_cash_bank', true)->value('id');

            if ($accountId === null || CashBankAccount::query()->where('account_id', $accountId)->exists()) {
                continue;
            }

            CashBankAccount::query()->create([
                'account_id' => $accountId,
                'type' => CashBankType::from($row['cash_bank_type']),
            ]);
        }
    }
}

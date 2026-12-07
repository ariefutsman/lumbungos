<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Setup;

use App\Domain\Accounting\Enums\AccountMappingKey;
use App\Domain\Accounting\Enums\AccountType;
use App\Domain\Accounting\Enums\CashFlowCategory;
use App\Domain\Accounting\Enums\NormalBalance;
use App\Domain\Accounting\Models\Account;
use App\Domain\Tenancy\Contracts\CompanySetupStep;
use App\Domain\Tenancy\Models\Company;
use App\Models\User;

/**
 * PRD 4 langkah 2: salin template COA (`database/data/coa-template.php`).
 *
 * Akun sistem (tidak bisa dihapus): header teratas, akun yang dipakai mapping default, dan Laba Tahun Berjalan.
 */
final class CopyDefaultChartOfAccounts implements CompanySetupStep
{
    public function run(Company $company, User $owner): void
    {
        $systemCodes = array_map(fn (AccountMappingKey $key): string => $key->defaultAccountCode(), AccountMappingKey::cases());
        $ids = [];
        $categories = [];

        foreach (self::template() as $row) {
            $type = AccountType::from($row['type']);

            $account = Account::query()->create([
                'parent_id' => $row['parent'] === null ? null : $ids[$row['parent']],
                'code' => $row['code'],
                'name' => $row['name'],
                'type' => $type,
                'normal_balance' => $row['normal'] === null ? $type->defaultNormalBalance() : NormalBalance::from($row['normal']),
                'is_header' => $row['header'],
                'is_system' => $row['parent'] === null || in_array($row['code'], $systemCodes, true),
                'is_cash_bank' => $row['cash_bank'],
                'cash_flow_category' => CashFlowCategory::defaultFor($row['code'], $type, $row['parent'] === null ? null : $categories[$row['parent']]),
            ]);

            $categories[$row['code']] = $account->cash_flow_category;

            $ids[$row['code']] = $account->id;
        }
    }

    /**
     * @return list<array{code: string, name: string, type: string, parent: string|null, header: bool, normal: string|null, cash_bank: bool, cash_bank_type: string|null}>
     */
    public static function template(): array
    {
        return require database_path('data/coa-template.php');
    }
}

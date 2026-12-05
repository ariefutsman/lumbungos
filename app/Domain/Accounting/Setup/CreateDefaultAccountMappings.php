<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Setup;

use App\Domain\Accounting\Enums\AccountMappingKey;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\AccountMapping;
use App\Domain\Tenancy\Contracts\CompanySetupStep;
use App\Domain\Tenancy\Models\Company;
use App\Models\User;

/**
 * PRD 4 langkah 4: akun default sesuai PRD 6.3.
 */
final class CreateDefaultAccountMappings implements CompanySetupStep
{
    public function run(Company $company, User $owner): void
    {
        $accounts = Account::query()->pluck('id', 'code');

        foreach (AccountMappingKey::cases() as $key) {
            AccountMapping::query()->create([
                'key' => $key->value,
                'account_id' => $accounts[$key->defaultAccountCode()],
            ]);
        }
    }
}

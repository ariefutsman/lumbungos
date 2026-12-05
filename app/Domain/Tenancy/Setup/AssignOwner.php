<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Setup;

use App\Domain\Tenancy\Contracts\CompanySetupStep;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanyMember;
use App\Models\User;

/**
 * PRD 4 langkah 7: user pembuat menjadi Owner.
 */
final class AssignOwner implements CompanySetupStep
{
    public function run(Company $company, User $owner): void
    {
        CompanyMember::query()->create([
            'user_id' => $owner->getKey(),
            'is_active' => true,
        ]);

        $owner->assignCompanyRole($company, CompanyRole::Owner);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Setup;

use App\Domain\Tenancy\Contracts\CompanySetupStep;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Warehouse;
use App\Models\User;

/**
 * PRD 4 langkah 1: cabang default "Pusat" dan gudang default "Gudang Utama".
 */
final class CreateDefaultBranchAndWarehouse implements CompanySetupStep
{
    public const BRANCH_CODE = 'PST';

    public const WAREHOUSE_CODE = 'UTAMA';

    public function run(Company $company, User $owner): void
    {
        $branch = Branch::query()->create([
            'code' => self::BRANCH_CODE,
            'name' => 'Pusat',
            'address' => $company->address,
            'phone' => $company->phone,
        ]);

        Warehouse::query()->create([
            'branch_id' => $branch->getKey(),
            'code' => self::WAREHOUSE_CODE,
            'name' => 'Gudang Utama',
            'address' => $company->address,
        ]);
    }
}

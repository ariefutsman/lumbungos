<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Setup;

use App\Domain\Inventory\Models\Unit;
use App\Domain\Tenancy\Contracts\CompanySetupStep;
use App\Domain\Tenancy\Models\Company;
use App\Models\User;

/**
 * Satuan bawaan agar produk bisa langsung dibuat (D-040). Idempoten.
 */
final class CreateDefaultUnits implements CompanySetupStep
{
    public const CODES = ['PCS', 'BOX', 'KG', 'LTR', 'UNIT', 'JAM'];

    public function run(Company $company, User $owner): void
    {
        foreach (self::CODES as $code) {
            Unit::query()->firstOrCreate(['code' => $code], ['name' => __('master.unit.defaults.'.$code)]);
        }
    }
}

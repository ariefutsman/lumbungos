<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Contracts;

use App\Domain\Tenancy\Models\Company;
use App\Models\User;

/**
 * Satu langkah onboarding perusahaan baru (PRD 4). Dijalankan dalam transaksi dan konteks perusahaan tersebut.
 */
interface CompanySetupStep
{
    public function run(Company $company, User $owner): void;
}

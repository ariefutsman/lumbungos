<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Setup;

use App\Domain\Period\Services\PeriodService;
use App\Domain\Tenancy\Contracts\CompanySetupStep;
use App\Domain\Tenancy\Models\Company;
use App\Models\User;

/**
 * PRD 4 langkah 5: tahun buku berjalan beserta 12 periode bulanan (Januari–Desember secara bawaan).
 */
final class CreateCurrentFiscalYear implements CompanySetupStep
{
    public function __construct(private readonly PeriodService $periods) {}

    public function run(Company $company, User $owner): void
    {
        $this->periods->createFiscalYear($this->periods->fiscalYearStartFor($this->periods->today()));
    }
}

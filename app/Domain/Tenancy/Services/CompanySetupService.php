<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Services;

use App\Domain\Accounting\Setup\CopyDefaultChartOfAccounts;
use App\Domain\Accounting\Setup\CreateCurrentFiscalYear;
use App\Domain\Accounting\Setup\CreateDefaultAccountMappings;
use App\Domain\Accounting\Setup\CreateDefaultDocumentNumberFormats;
use App\Domain\Tenancy\Contracts\CompanySetupStep;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Setup\AssignOwner;
use App\Domain\Tenancy\Setup\CreateDefaultBranchAndWarehouse;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Onboarding perusahaan baru (PRD 4). Langkah dijalankan berurutan dalam satu transaksi.
 *
 * Langkah 1 (cabang & gudang), 2 (COA), 4 (akun default), 5 (periode), 6 (penomoran), dan 7 (Owner).
 * Langkah 3 (pengaturan pajak default) ditambahkan di Fase 3.
 */
final class CompanySetupService
{
    /** @var list<class-string<CompanySetupStep>> */
    private const STEPS = [
        CreateDefaultBranchAndWarehouse::class,
        CopyDefaultChartOfAccounts::class,
        CreateDefaultAccountMappings::class,
        CreateCurrentFiscalYear::class,
        CreateDefaultDocumentNumberFormats::class,
        AssignOwner::class,
    ];

    public function __construct(private readonly CurrentCompany $currentCompany) {}

    public function setUp(Company $company, User $owner): void
    {
        DB::transaction(function () use ($company, $owner): void {
            $this->currentCompany->run($company, function (Company $company) use ($owner): void {
                foreach ($this->steps() as $step) {
                    $step->run($company, $owner);
                }
            });
        });
    }

    /**
     * @return list<CompanySetupStep>
     */
    public function steps(): array
    {
        return array_map(fn (string $class): CompanySetupStep => app($class), self::STEPS);
    }
}

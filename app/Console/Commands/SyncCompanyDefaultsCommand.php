<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\CashBank\Setup\CreateDefaultCashBankAccounts;
use App\Domain\Inventory\Setup\CreateDefaultUnits;
use App\Domain\Tax\Setup\CreateDefaultTaxSettings;
use App\Domain\Tenancy\Contracts\CompanySetupStep;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Melengkapi data bawaan Fase 3 (tarif & pengaturan pajak, satuan, detail rekening kas/bank)
 * untuk perusahaan yang dibuat sebelum fitur itu ada. Aman dijalankan berulang (idempoten).
 */
class SyncCompanyDefaultsCommand extends Command
{
    protected $signature = 'lumbungos:sync-company-defaults';

    protected $description = 'Lengkapi data bawaan (pajak, satuan, rekening kas/bank) untuk perusahaan yang sudah ada';

    /** @var list<class-string<CompanySetupStep>> */
    private const STEPS = [
        CreateDefaultTaxSettings::class,
        CreateDefaultUnits::class,
        CreateDefaultCashBankAccounts::class,
    ];

    public function handle(CurrentCompany $currentCompany): int
    {
        Company::query()->orderBy('id')->each(function (Company $company) use ($currentCompany): void {
            $owner = User::query()->find($company->created_by) ?? new User;

            $currentCompany->run($company, fn () => DB::transaction(function () use ($company, $owner): void {
                foreach (self::STEPS as $step) {
                    app($step)->run($company, $owner);
                }
            }));

            $this->line("✓ {$company->name}");
        });

        return self::SUCCESS;
    }
}

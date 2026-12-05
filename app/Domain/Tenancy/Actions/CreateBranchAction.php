<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Enums\PlanLimit;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Domain\Tenancy\Services\PlanLimitGuard;
use Illuminate\Support\Facades\DB;

final class CreateBranchAction
{
    public function __construct(
        private readonly CurrentCompany $currentCompany,
        private readonly PlanLimitGuard $limits,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): Branch
    {
        $company = $this->currentCompany->getOrFail();

        return DB::transaction(function () use ($company, $data): Branch {
            // Kunci baris perusahaan agar dua permintaan bersamaan tidak melewati batas paket.
            $company->newQuery()->whereKey($company->getKey())->lockForUpdate()->first();

            $this->limits->ensureCanAdd($company, PlanLimit::Branches);

            $data['code'] = mb_strtoupper(trim((string) $data['code']));
            unset($data['company_id']);

            return Branch::query()->create($data);
        });
    }
}

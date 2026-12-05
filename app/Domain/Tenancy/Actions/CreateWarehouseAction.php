<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Enums\PlanLimit;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Warehouse;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Domain\Tenancy\Services\PlanLimitGuard;
use Illuminate\Support\Facades\DB;

final class CreateWarehouseAction
{
    public function __construct(
        private readonly CurrentCompany $currentCompany,
        private readonly PlanLimitGuard $limits,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): Warehouse
    {
        $company = $this->currentCompany->getOrFail();

        return DB::transaction(function () use ($company, $data): Warehouse {
            $company->newQuery()->whereKey($company->getKey())->lockForUpdate()->first();

            $this->limits->ensureCanAdd($company, PlanLimit::Warehouses);

            // Cabang wajib milik perusahaan aktif (global scope menolak cabang perusahaan lain).
            Branch::query()->findOrFail($data['branch_id']);

            $data['code'] = mb_strtoupper(trim((string) $data['code']));
            unset($data['company_id']);

            return Warehouse::query()->create($data);
        });
    }
}

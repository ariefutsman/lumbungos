<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Services;

use App\Domain\Tenancy\Enums\PlanLimit;
use App\Domain\Tenancy\Exceptions\PlanLimitExceeded;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Warehouse;
use Illuminate\Support\Facades\DB;

/**
 * Menegakkan batas paket (jumlah cabang, gudang, user) sebelum data baru dibuat.
 */
final class PlanLimitGuard
{
    public function __construct(private readonly SubscriptionStatusService $subscriptions) {}

    /**
     * @throws PlanLimitExceeded
     */
    public function ensureCanAdd(Company $company, PlanLimit $limit): void
    {
        $plan = $this->subscriptions->effectivePlan($company);
        $max = $plan?->getAttribute($limit->column());

        if ($plan === null || $max === null) {
            return;
        }

        if ($this->count($company, $limit) >= (int) $max) {
            throw PlanLimitExceeded::for($limit, (int) $max, $plan->name);
        }
    }

    public function count(Company $company, PlanLimit $limit): int
    {
        return match ($limit) {
            PlanLimit::Branches => Branch::withoutCompanyScope()->whereBelongsTo($company)->count(),
            PlanLimit::Warehouses => Warehouse::withoutCompanyScope()->whereBelongsTo($company)->count(),
            PlanLimit::Users => DB::table('company_user')
                ->where('company_id', $company->getKey())
                ->where('is_active', true)
                ->count(),
        };
    }
}

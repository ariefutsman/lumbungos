<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Enums\SubscriptionStatus;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Models\Subscription;
use App\Domain\Tenancy\Services\SubscriptionStatusService;
use App\Models\User;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Super Admin: mencatat langganan berbayar (pembayaran manual, PRD 4.1).
 *
 * Bila tanggal mulai kosong, langganan baru dimulai sehari setelah langganan terakhir berakhir
 * (atau hari ini bila sudah lewat), sehingga perpanjangan tidak memotong masa yang tersisa.
 */
final class RecordSubscriptionAction
{
    public function __construct(private readonly SubscriptionStatusService $subscriptions) {}

    /**
     * @param  array{plan_id: int|string, starts_on?: string|null, ends_on?: string|null, price?: string|null, paid_at?: string|null, payment_reference?: string|null, notes?: string|null}  $data
     */
    public function execute(User $actor, Company $company, array $data): Subscription
    {
        if (! $actor->isSuperAdmin()) {
            throw new InvalidArgumentException('Hanya Super Admin yang boleh mencatat langganan.');
        }

        $plan = Plan::query()->findOrFail($data['plan_id']);

        $startsOn = filled($data['starts_on'] ?? null)
            ? CarbonImmutable::parse($data['starts_on'])->startOfDay()
            : $this->defaultStart($company);

        $endsOn = filled($data['ends_on'] ?? null)
            ? CarbonImmutable::parse($data['ends_on'])->startOfDay()
            : $startsOn->addDays($plan->duration_days - 1);

        if ($endsOn->lessThan($startsOn)) {
            throw new InvalidArgumentException(__('app.errors.subscription_period'));
        }

        return Subscription::query()->create([
            'company_id' => $company->getKey(),
            'plan_id' => $plan->getKey(),
            'status' => $plan->is_trial ? SubscriptionStatus::Trial : SubscriptionStatus::Active,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'price' => filled($data['price'] ?? null) ? (string) $data['price'] : $plan->price,
            'paid_at' => $data['paid_at'] ?? null,
            'payment_reference' => $data['payment_reference'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);
    }

    public function defaultStart(Company $company): CarbonImmutable
    {
        $today = $this->subscriptions->today($company);
        $latest = $this->subscriptions->latest($company);

        if ($latest === null || $latest->ends_on->lessThan($today)) {
            return $today;
        }

        return $latest->ends_on->addDay();
    }
}

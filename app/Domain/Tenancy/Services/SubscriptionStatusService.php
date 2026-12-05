<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Services;

use App\Domain\Tenancy\Enums\SubscriptionStatus;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Models\Subscription;
use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Status langganan perusahaan (PRD 4.1). Langganan dianggap aktif bila ada langganan
 * (trial/aktif) yang tanggalnya mencakup hari ini menurut zona waktu perusahaan.
 */
final class SubscriptionStatusService
{
    public function today(Company $company): CarbonImmutable
    {
        return CarbonImmutable::now($company->timezone ?: config('app.timezone'))->startOfDay();
    }

    public function current(Company $company): ?Subscription
    {
        return Subscription::query()
            ->whereBelongsTo($company)
            ->coveringDate($this->today($company))
            ->with('plan')
            ->orderByDesc('ends_on')
            ->first();
    }

    public function latest(Company $company): ?Subscription
    {
        return Subscription::query()
            ->whereBelongsTo($company)
            ->where('status', '!=', SubscriptionStatus::Cancelled->value)
            ->with('plan')
            ->orderByDesc('ends_on')
            ->first();
    }

    public function hasActiveSubscription(Company $company): bool
    {
        return $this->current($company) !== null;
    }

    /**
     * Paket yang menentukan batas: paket langganan aktif, atau paket terakhir bila sudah habis.
     */
    public function effectivePlan(Company $company): ?Plan
    {
        return ($this->current($company) ?? $this->latest($company))?->plan;
    }

    /**
     * Mulai masa uji coba untuk perusahaan baru.
     */
    public function startTrial(Company $company): Subscription
    {
        $plan = Plan::query()->where('is_trial', true)->where('is_active', true)->orderBy('sort_order')->first()
            ?? throw new RuntimeException('Paket uji coba belum tersedia. Jalankan PlanSeeder.');

        $startsOn = $this->today($company);

        return Subscription::query()->create([
            'company_id' => $company->getKey(),
            'plan_id' => $plan->getKey(),
            'status' => SubscriptionStatus::Trial,
            'starts_on' => $startsOn,
            'ends_on' => $startsOn->addDays($plan->duration_days - 1),
            'price' => '0',
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Services;

use App\Domain\Tenancy\Exceptions\MissingCompanyContext;
use App\Domain\Tenancy\Models\Company;

/**
 * Perusahaan aktif untuk request/job saat ini (sumber tunggal untuk global scope `company_id`).
 *
 * Diisi otomatis saat Filament menetapkan tenant (event TenantSet), atau secara eksplisit
 * lewat `run()` di job, perintah artisan, dan seeder.
 */
final class CurrentCompany
{
    private ?Company $company = null;

    private ?bool $readOnly = null;

    public function set(?Company $company): void
    {
        $this->company = $company;
        $this->readOnly = null;

        setPermissionsTeamId($company?->getKey());
    }

    public function get(): ?Company
    {
        return $this->company;
    }

    public function id(): ?int
    {
        $id = $this->company?->getKey();

        return $id === null ? null : (int) $id;
    }

    public function has(): bool
    {
        return $this->company !== null;
    }

    public function getOrFail(): Company
    {
        return $this->company ?? throw new MissingCompanyContext;
    }

    /**
     * Jalankan callback dalam konteks perusahaan tertentu, lalu kembalikan konteks sebelumnya.
     *
     * @template T
     *
     * @param  callable(Company): T  $callback
     * @return T
     */
    public function run(Company $company, callable $callback): mixed
    {
        $previous = $this->company;
        $previousReadOnly = $this->readOnly;

        $this->set($company);

        try {
            return $callback($company);
        } finally {
            $this->set($previous);
            $this->readOnly = $previousReadOnly;
        }
    }

    public function forget(): void
    {
        $this->set(null);
    }

    /**
     * Mode baca-saja bila langganan tidak aktif (PRD 4.1). Dihitung sekali per request.
     */
    public function isReadOnly(): bool
    {
        if ($this->company === null) {
            return false;
        }

        return $this->readOnly ??= ! app(SubscriptionStatusService::class)->hasActiveSubscription($this->company);
    }
}

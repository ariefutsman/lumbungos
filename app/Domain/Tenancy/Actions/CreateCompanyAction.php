<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\CompanySetupService;
use App\Domain\Tenancy\Services\SubscriptionStatusService;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Membuat perusahaan baru milik user: data perusahaan, onboarding (CompanySetupService), dan masa uji coba.
 */
final class CreateCompanyAction
{
    public function __construct(
        private readonly CompanySetupService $setup,
        private readonly SubscriptionStatusService $subscriptions,
    ) {}

    /**
     * @param  array{name: string, legal_name?: string|null, npwp?: string|null, address?: string|null, phone?: string|null, email?: string|null, timezone?: string|null}  $data
     */
    public function execute(User $owner, array $data): Company
    {
        return DB::transaction(function () use ($owner, $data): Company {
            $company = new Company([
                'name' => trim($data['name']),
                'legal_name' => $data['legal_name'] ?? null,
                'npwp' => $data['npwp'] ?? null,
                'address' => $data['address'] ?? null,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? $owner->email,
                'timezone' => $data['timezone'] ?? config('app.timezone'),
            ]);
            $company->created_by = $owner->getKey();
            $company->updated_by = $owner->getKey();
            $company->save();

            $this->setup->setUp($company, $owner);
            $this->subscriptions->startTrial($company);

            return $company;
        });
    }
}

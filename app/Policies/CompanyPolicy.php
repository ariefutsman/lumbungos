<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Models\User;

class CompanyPolicy
{
    /**
     * Daftar semua perusahaan hanya di panel platform.
     */
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, Company $company): bool
    {
        return $user->isSuperAdmin() || $this->isCurrentMember($user, $company);
    }

    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Profil perusahaan: anggota dengan `company.update` di perusahaan aktif. Super Admin di panel platform.
     */
    public function update(User $user, Company $company): bool
    {
        if ($this->isCurrent($company)) {
            return $user->can(Permission::CompanyUpdate->value);
        }

        return $user->isSuperAdmin();
    }

    public function delete(User $user, Company $company): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    private function isCurrent(Company $company): bool
    {
        return app(CurrentCompany::class)->id() === (int) $company->getKey();
    }

    private function isCurrentMember(User $user, Company $company): bool
    {
        return $this->isCurrent($company) && $user->canAccessTenant($company);
    }
}

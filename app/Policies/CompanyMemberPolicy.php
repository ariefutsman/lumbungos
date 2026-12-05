<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Models\CompanyMember;
use App\Models\User;

class CompanyMemberPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::UserView->value);
    }

    public function view(User $user, CompanyMember $member): bool
    {
        return $user->can(Permission::UserView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::UserManage->value);
    }

    public function update(User $user, CompanyMember $member): bool
    {
        return $user->can(Permission::UserManage->value);
    }

    /**
     * Anggota tidak dihapus; nonaktifkan agar riwayat transaksi tetap terhubung.
     */
    public function delete(User $user, CompanyMember $member): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

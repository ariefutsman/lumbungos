<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;

class BranchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::BranchView->value);
    }

    public function view(User $user, Branch $branch): bool
    {
        return $user->can(Permission::BranchView->value)
            && app(BranchAccess::class)->canAccessBranch($user, $branch->id);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::BranchManage->value);
    }

    public function update(User $user, Branch $branch): bool
    {
        return $user->can(Permission::BranchManage->value)
            && app(BranchAccess::class)->canAccessBranch($user, $branch->id);
    }

    /**
     * Cabang tidak dihapus; nonaktifkan lewat kolom "Aktif" (DECISIONS D-021).
     */
    public function delete(User $user, Branch $branch): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

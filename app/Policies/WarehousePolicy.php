<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Models\Warehouse;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;

class WarehousePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::WarehouseView->value);
    }

    public function view(User $user, Warehouse $warehouse): bool
    {
        return $user->can(Permission::WarehouseView->value)
            && app(BranchAccess::class)->canAccessBranch($user, $warehouse->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::WarehouseManage->value);
    }

    public function update(User $user, Warehouse $warehouse): bool
    {
        return $user->can(Permission::WarehouseManage->value)
            && app(BranchAccess::class)->canAccessBranch($user, $warehouse->branch_id);
    }

    public function delete(User $user, Warehouse $warehouse): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

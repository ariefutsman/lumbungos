<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Master pelanggan, supplier, produk (PRD 5): Owner/Admin/Akuntan penuh, Kasir lihat saja.
 */
abstract class MasterDataPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::MasterView->value);
    }

    public function view(User $user, Model $model): bool
    {
        return $user->can(Permission::MasterView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::MasterManage->value);
    }

    public function update(User $user, Model $model): bool
    {
        return $user->can(Permission::MasterManage->value);
    }

    public function delete(User $user, Model $model): bool
    {
        return $user->can(Permission::MasterManage->value) && $this->deletable($model);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    protected function deletable(Model $model): bool
    {
        return true;
    }
}

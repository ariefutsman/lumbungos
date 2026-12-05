<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Rekening kas/bank (D-041): dilihat oleh peran yang punya akses kas, dikelola oleh pengelola COA (Owner & Akuntan)
 * karena membuat/mengubah akun COA.
 */
class CashBankAccountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::CashView->value) || $user->can(Permission::CoaManage->value);
    }

    public function view(User $user, CashBankAccount $cashBank): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::CoaManage->value);
    }

    public function update(User $user, CashBankAccount $cashBank): bool
    {
        return $user->can(Permission::CoaManage->value);
    }

    public function delete(User $user, CashBankAccount $cashBank): bool
    {
        return $user->can(Permission::CoaManage->value);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

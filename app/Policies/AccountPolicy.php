<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Accounting\Actions\DeleteAccountAction;
use App\Domain\Accounting\Models\Account;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Bagan akun: Owner & Akuntan (PRD 5 "COA & mapping akun").
 */
class AccountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::CoaManage->value);
    }

    public function view(User $user, Account $account): bool
    {
        return $user->can(Permission::CoaManage->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::CoaManage->value);
    }

    public function update(User $user, Account $account): bool
    {
        return $user->can(Permission::CoaManage->value);
    }

    public function delete(User $user, Account $account): bool
    {
        return $user->can(Permission::CoaManage->value)
            && app(DeleteAccountAction::class)->blockingReason($account) === null;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

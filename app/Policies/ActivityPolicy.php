<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Audit\Models\Activity;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Audit log (PRD 5): Owner, Admin, dan Akuntan melihat; Kasir tidak. Log tidak bisa dibuat, diubah, atau dihapus dari aplikasi.
 */
class ActivityPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::AuditView->value);
    }

    public function view(User $user, Activity $activity): bool
    {
        return $user->can(Permission::AuditView->value);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Activity $activity): bool
    {
        return false;
    }

    public function delete(User $user, Activity $activity): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\CashBank\Models\BankReconciliation;
use App\Domain\CashBank\Models\BankRule;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Aturan bank & rekonsiliasi (PRD 10.2): Owner dan Akuntan (`bank.reconcile`). Rekonsiliasi tersimpan tidak bisa diubah/dihapus.
 */
class BankRulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::BankReconcile->value);
    }

    public function view(User $user, BankRule|BankReconciliation $model): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, BankRule|BankReconciliation $model): bool
    {
        return $model instanceof BankRule && $this->viewAny($user);
    }

    public function delete(User $user, BankRule|BankReconciliation $model): bool
    {
        return $this->update($user, $model);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

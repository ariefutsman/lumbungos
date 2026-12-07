<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\CashBank\Models\BankStatement;
use App\Domain\CashBank\Models\BankStatementLine;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Mutasi bank (PRD 10.2, D-093): impor = `import.run` (Owner, Admin, Akuntan); pencocokan, buat transaksi,
 * hapus file mutasi = `bank.reconcile` (Owner, Akuntan).
 */
class BankStatementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ImportRun->value) || $user->can(Permission::BankReconcile->value);
    }

    public function view(User $user, BankStatement|BankStatementLine $model): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ImportRun->value);
    }

    public function update(User $user, BankStatement|BankStatementLine $model): bool
    {
        return false;
    }

    public function reconcile(User $user, BankStatement|BankStatementLine|null $model = null): bool
    {
        return $user->can(Permission::BankReconcile->value);
    }

    public function delete(User $user, BankStatement|BankStatementLine $model): bool
    {
        return $model instanceof BankStatement && $user->can(Permission::BankReconcile->value) && $model->matched_count === 0;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

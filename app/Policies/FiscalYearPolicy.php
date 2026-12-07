<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Period\Models\FiscalYear;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Tahun buku & periode: Owner & Akuntan (pemegang hak tutup buku, PRD 5). Tutup tahun & buka kembali: Owner (PRD 5, 11.3).
 */
class FiscalYearPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::PeriodCloseMonth->value);
    }

    public function view(User $user, FiscalYear $fiscalYear): bool
    {
        return $user->can(Permission::PeriodCloseMonth->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::PeriodCloseMonth->value);
    }

    public function update(User $user, FiscalYear $fiscalYear): bool
    {
        return false;
    }

    public function delete(User $user, FiscalYear $fiscalYear): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function close(User $user, FiscalYear $fiscalYear): bool
    {
        return $user->can(Permission::PeriodCloseYear->value) && ! $fiscalYear->isClosed();
    }

    public function reopen(User $user, FiscalYear $fiscalYear): bool
    {
        return $user->can(Permission::PeriodReopen->value) && $fiscalYear->isClosed();
    }
}

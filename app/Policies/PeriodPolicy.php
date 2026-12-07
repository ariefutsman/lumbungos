<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Period\Models\Period;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Periode bulanan (PRD 5, 11.2): tutup bulan Owner & Akuntan; buka kembali hanya Owner.
 */
class PeriodPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::PeriodCloseMonth->value);
    }

    public function view(User $user, Period $period): bool
    {
        return $user->can(Permission::PeriodCloseMonth->value);
    }

    public function close(User $user, Period $period): bool
    {
        return $user->can(Permission::PeriodCloseMonth->value) && ! $period->isClosed();
    }

    public function reopen(User $user, Period $period): bool
    {
        return $user->can(Permission::PeriodReopen->value) && $period->isClosed();
    }
}

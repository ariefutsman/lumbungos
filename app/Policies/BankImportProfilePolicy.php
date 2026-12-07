<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\CashBank\Models\BankImportProfile;
use App\Domain\CashBank\Models\BankStatement;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Profil impor mutasi (D-094): dikelola oleh yang berhak mengimpor (`import.run`).
 * Profil yang sudah dipakai file mutasi tidak bisa dihapus.
 */
class BankImportProfilePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ImportRun->value);
    }

    public function view(User $user, BankImportProfile $profile): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, BankImportProfile $profile): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, BankImportProfile $profile): bool
    {
        return $this->viewAny($user) && ! BankStatement::query()->where('bank_import_profile_id', $profile->id)->exists();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

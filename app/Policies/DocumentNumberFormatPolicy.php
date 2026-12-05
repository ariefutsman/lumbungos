<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Accounting\Models\DocumentNumberFormat;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Penomoran dokumen termasuk pengaturan perusahaan: Owner & Admin (PRD 5). Jenis dokumen tetap, hanya formatnya yang diubah.
 */
class DocumentNumberFormatPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::CompanyUpdate->value);
    }

    public function view(User $user, DocumentNumberFormat $format): bool
    {
        return $user->can(Permission::CompanyUpdate->value);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, DocumentNumberFormat $format): bool
    {
        return $user->can(Permission::CompanyUpdate->value);
    }

    public function delete(User $user, DocumentNumberFormat $format): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

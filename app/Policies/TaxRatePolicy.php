<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Tax\Actions\DeleteTaxRateAction;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Tarif pajak: dikelola Owner & Akuntan ("Pengaturan pajak", PRD 5); peran dengan akses master boleh melihat.
 */
class TaxRatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::TaxManage->value) || $user->can(Permission::MasterView->value);
    }

    public function view(User $user, TaxRate $rate): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::TaxManage->value);
    }

    public function update(User $user, TaxRate $rate): bool
    {
        return $user->can(Permission::TaxManage->value);
    }

    public function delete(User $user, TaxRate $rate): bool
    {
        return $user->can(Permission::TaxManage->value)
            && app(DeleteTaxRateAction::class)->blockingReason($rate) === null;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

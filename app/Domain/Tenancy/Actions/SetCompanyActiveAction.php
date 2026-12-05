<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Models\Company;
use App\Models\User;
use InvalidArgumentException;

/**
 * Super Admin: menangguhkan atau mengaktifkan kembali perusahaan.
 */
final class SetCompanyActiveAction
{
    public function execute(User $actor, Company $company, bool $active, ?string $reason = null): Company
    {
        if (! $actor->isSuperAdmin()) {
            throw new InvalidArgumentException('Hanya Super Admin yang boleh mengubah status perusahaan.');
        }

        if (! $active && blank($reason)) {
            throw new InvalidArgumentException(__('app.errors.suspend_reason_required'));
        }

        $company->forceFill([
            'is_active' => $active,
            'suspended_reason' => $active ? null : trim((string) $reason),
        ])->save();

        return $company;
    }
}

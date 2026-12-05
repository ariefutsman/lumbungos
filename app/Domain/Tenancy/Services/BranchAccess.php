<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Services;

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Menentukan cabang yang boleh diakses user di perusahaan aktif (PRD 5).
 *
 * - Owner: selalu semua cabang.
 * - Admin/Akuntan: semua cabang, kecuali dibatasi lewat `branch_user`.
 * - Kasir: hanya cabang di `branch_user` (wajib minimal satu).
 */
final class BranchAccess
{
    /** @var array<string, list<int>|null> */
    private array $cache = [];

    /**
     * @return list<int>|null null = semua cabang
     */
    public function branchIdsFor(User $user, ?Company $company = null): ?array
    {
        $company ??= app(CurrentCompany::class)->get();

        if ($company === null) {
            return [];
        }

        $key = $company->getKey().':'.$user->getKey();

        if (array_key_exists($key, $this->cache)) {
            return $this->cache[$key];
        }

        $role = $user->roleIn($company);

        if ($role === null) {
            return $this->cache[$key] = [];
        }

        if ($role === CompanyRole::Owner) {
            return $this->cache[$key] = null;
        }

        $ids = DB::table('branch_user')
            ->where('company_id', $company->getKey())
            ->where('user_id', $user->getKey())
            ->orderBy('branch_id')
            ->pluck('branch_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        if ($ids === [] && ! $role->requiresBranch()) {
            return $this->cache[$key] = null;
        }

        return $this->cache[$key] = $ids;
    }

    public function canAccessBranch(User $user, int $branchId, ?Company $company = null): bool
    {
        $ids = $this->branchIdsFor($user, $company);

        return $ids === null || in_array($branchId, $ids, true);
    }

    public function flush(): void
    {
        $this->cache = [];
    }
}

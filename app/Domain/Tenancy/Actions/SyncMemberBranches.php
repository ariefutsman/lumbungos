<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Exceptions\MemberManagementException;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Menyimpan pembatasan cabang user di perusahaan aktif (`branch_user`).
 */
final class SyncMemberBranches
{
    /**
     * @param  list<int|string>  $branchIds
     */
    public function execute(Company $company, User $user, CompanyRole $role, array $branchIds): void
    {
        // Owner selalu semua cabang; pembatasan diabaikan.
        if ($role === CompanyRole::Owner) {
            $branchIds = [];
        }

        $ids = Branch::query()
            ->whereKey(array_map('intval', $branchIds))
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        if (count($ids) !== count(array_unique(array_map('intval', $branchIds)))) {
            throw MemberManagementException::make('invalid_branch');
        }

        if ($role->requiresBranch() && $ids === []) {
            throw MemberManagementException::make('cashier_requires_branch');
        }

        DB::table('branch_user')
            ->where('company_id', $company->getKey())
            ->where('user_id', $user->getKey())
            ->delete();

        $now = now();

        DB::table('branch_user')->insert(array_map(fn (int $branchId): array => [
            'company_id' => $company->getKey(),
            'branch_id' => $branchId,
            'user_id' => $user->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
        ], $ids));

        app(BranchAccess::class)->flush();
    }
}

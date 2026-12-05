<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Enums\PlanLimit;
use App\Domain\Tenancy\Exceptions\MemberManagementException;
use App\Domain\Tenancy\Models\CompanyMember;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Domain\Tenancy\Services\PlanLimitGuard;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Menambah user ke perusahaan aktif. Email baru: akun dibuat dengan kata sandi awal.
 * Email terdaftar: akun yang ada ditautkan (nama & kata sandinya tidak diubah).
 */
final class AddCompanyMemberAction
{
    public function __construct(
        private readonly CurrentCompany $currentCompany,
        private readonly PlanLimitGuard $limits,
        private readonly SyncMemberBranches $syncBranches,
    ) {}

    /**
     * @param  array{name?: string|null, email: string, password?: string|null, role: CompanyRole|string, branch_ids?: list<int|string>}  $data
     */
    public function execute(User $actor, #[SensitiveParameter] array $data): CompanyMember
    {
        $company = $this->currentCompany->getOrFail();
        $role = $data['role'] instanceof CompanyRole ? $data['role'] : CompanyRole::from($data['role']);

        if ($role === CompanyRole::Owner && ! $actor->hasCompanyRole($company, CompanyRole::Owner)) {
            throw MemberManagementException::make('only_owner_can_assign_owner');
        }

        return DB::transaction(function () use ($company, $data, $role): CompanyMember {
            $company->newQuery()->whereKey($company->getKey())->lockForUpdate()->first();

            $email = mb_strtolower(trim($data['email']));
            $user = User::query()->where('email', $email)->first();

            $existing = $user === null ? null : CompanyMember::query()->where('user_id', $user->getKey())->first();

            if ($existing?->is_active) {
                throw MemberManagementException::make('already_member');
            }

            $this->limits->ensureCanAdd($company, PlanLimit::Users);

            if ($user === null) {
                if (blank($data['name'] ?? null) || blank($data['password'] ?? null)) {
                    throw MemberManagementException::make('new_user_requires_name_and_password');
                }

                $user = User::query()->create([
                    'name' => trim((string) $data['name']),
                    'email' => $email,
                    'password' => $data['password'],
                ]);
            }

            if ($existing !== null) {
                $existing->update(['is_active' => true]);
                $member = $existing;
            } else {
                $member = CompanyMember::query()->create([
                    'user_id' => $user->getKey(),
                    'is_active' => true,
                ]);
            }

            $user->assignCompanyRole($company, $role);
            $this->syncBranches->execute($company, $user, $role, $data['branch_ids'] ?? []);

            return $member->refresh();
        });
    }
}

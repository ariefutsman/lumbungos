<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Exceptions\MemberManagementException;
use App\Domain\Tenancy\Models\CompanyMember;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Mengubah peran, cabang, dan status aktif anggota perusahaan.
 *
 * Aturan pengaman (DECISIONS D-020):
 * - Hanya Owner yang boleh memberi atau mencabut peran Owner.
 * - Perusahaan selalu punya minimal satu Owner aktif.
 * - User tidak bisa menonaktifkan atau menurunkan perannya sendiri.
 */
final class UpdateCompanyMemberAction
{
    public function __construct(
        private readonly CurrentCompany $currentCompany,
        private readonly SyncMemberBranches $syncBranches,
    ) {}

    /**
     * @param  array{role: CompanyRole|string, branch_ids?: list<int|string>, is_active: bool}  $data
     */
    public function execute(User $actor, CompanyMember $member, array $data): CompanyMember
    {
        $company = $this->currentCompany->getOrFail();
        $user = $member->user;
        $newRole = $data['role'] instanceof CompanyRole ? $data['role'] : CompanyRole::from($data['role']);
        $currentRole = $user->roleIn($company);
        $isActive = (bool) $data['is_active'];
        $actorIsOwner = $actor->hasCompanyRole($company, CompanyRole::Owner);

        if (($newRole === CompanyRole::Owner || $currentRole === CompanyRole::Owner) && $newRole !== $currentRole && ! $actorIsOwner) {
            throw MemberManagementException::make('only_owner_can_assign_owner');
        }

        if ($currentRole === CompanyRole::Owner && ! $actorIsOwner) {
            throw MemberManagementException::make('only_owner_can_edit_owner');
        }

        if ($user->is($actor) && (! $isActive || $newRole !== $currentRole)) {
            throw MemberManagementException::make('cannot_change_self');
        }

        return DB::transaction(function () use ($company, $member, $user, $newRole, $currentRole, $isActive, $data): CompanyMember {
            $company->newQuery()->whereKey($company->getKey())->lockForUpdate()->first();

            $losesOwner = $currentRole === CompanyRole::Owner && ($newRole !== CompanyRole::Owner || ! $isActive);

            if ($losesOwner && $this->activeOwnerCount() <= 1) {
                throw MemberManagementException::make('last_owner');
            }

            $member->update(['is_active' => $isActive]);
            $user->assignCompanyRole($company, $newRole);
            $this->syncBranches->execute($company, $user, $newRole, $data['branch_ids'] ?? []);

            return $member->refresh();
        });
    }

    private function activeOwnerCount(): int
    {
        return CompanyMember::query()
            ->where('is_active', true)
            ->with(['user', 'company'])
            ->get()
            ->filter(fn (CompanyMember $member): bool => $member->role() === CompanyRole::Owner)
            ->count();
    }
}

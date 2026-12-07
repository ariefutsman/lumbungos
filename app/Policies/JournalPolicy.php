<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;

/**
 * Jurnal umum: Owner & Akuntan (PRD 5). Void hanya untuk jurnal posted yang bukan pembalik, bukan dari dokumen,
 * dan bukan jurnal penutup (dibalik lewat buka kembali tahun buku).
 */
class JournalPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::JournalView->value);
    }

    public function view(User $user, Journal $journal): bool
    {
        return $user->can(Permission::JournalView->value) && $this->inBranch($user, $journal);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::JournalCreate->value);
    }

    public function update(User $user, Journal $journal): bool
    {
        return $user->can(Permission::JournalCreate->value) && $journal->isEditable() && $this->inBranch($user, $journal);
    }

    public function delete(User $user, Journal $journal): bool
    {
        return $user->can(Permission::JournalCreate->value) && $journal->isDeletable() && $this->inBranch($user, $journal);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function post(User $user, Journal $journal): bool
    {
        return $user->can(Permission::JournalPost->value) && $journal->isDraft() && $this->inBranch($user, $journal);
    }

    public function void(User $user, Journal $journal): bool
    {
        return $user->can(Permission::JournalVoid->value)
            && $journal->isPosted()
            && ! in_array($journal->origin, [JournalOrigin::Reversal, JournalOrigin::Document, JournalOrigin::Closing], true)
            && $this->inBranch($user, $journal);
    }

    private function inBranch(User $user, Journal $journal): bool
    {
        return app(BranchAccess::class)->canAccessBranch($user, $journal->branch_id);
    }
}

<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Inventory\Enums\StockAdjustmentKind;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;

/**
 * Dokumen persediaan (PRD 5): Owner, Admin, Akuntan. Saldo awal stok hanya Owner & Akuntan, sama seperti saldo awal akun (D-044).
 * Akses dibatasi cabang gudang; transfer terlihat dari cabang asal atau tujuan, tetapi diubah/diposting hanya bila keduanya bisa diakses (D-053).
 */
class StockDocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::InventoryView->value);
    }

    public function view(User $user, StockAdjustment|StockTransfer|StockOpname $document): bool
    {
        return $user->can(Permission::InventoryView->value)
            && $this->openingAllowed($user, $document, Permission::JournalView)
            && $this->inBranch($user, $document, viewing: true);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::InventoryManage->value);
    }

    public function update(User $user, StockAdjustment|StockTransfer|StockOpname $document): bool
    {
        return $user->can(Permission::InventoryManage->value)
            && $document->isDraft()
            && $this->openingAllowed($user, $document, Permission::JournalCreate)
            && $this->inBranch($user, $document);
    }

    public function delete(User $user, StockAdjustment|StockTransfer|StockOpname $document): bool
    {
        return $this->update($user, $document);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function post(User $user, StockAdjustment|StockTransfer|StockOpname $document): bool
    {
        return $this->update($user, $document) && $this->openingAllowed($user, $document, Permission::JournalPost);
    }

    /**
     * Void dokumen posted (PRD 5 & 8): Owner & Akuntan (`journal.void`) yang mengakses semua cabang dokumen.
     */
    public function void(User $user, StockAdjustment|StockTransfer|StockOpname $document): bool
    {
        return $user->can(Permission::JournalVoid->value)
            && $document->isPosted()
            && $this->inBranch($user, $document);
    }

    public function viewAnyOpening(User $user): bool
    {
        return $user->can(Permission::InventoryView->value) && $user->can(Permission::JournalView->value);
    }

    public function createOpening(User $user): bool
    {
        return $user->can(Permission::InventoryManage->value) && $user->can(Permission::JournalCreate->value);
    }

    private function openingAllowed(User $user, StockAdjustment|StockTransfer|StockOpname $document, Permission $permission): bool
    {
        if (! $document instanceof StockAdjustment || $document->kind !== StockAdjustmentKind::Opening) {
            return true;
        }

        // Melihat cukup journal.view (tetap berlaku di mode baca-saja); mengubah/posting butuh journal.create.
        return $permission === Permission::JournalView
            ? $user->can(Permission::JournalView->value)
            : $user->can(Permission::JournalCreate->value) && $user->can($permission->value);
    }

    private function inBranch(User $user, StockAdjustment|StockTransfer|StockOpname $document, bool $viewing = false): bool
    {
        $access = app(BranchAccess::class);
        $source = $access->canAccessBranch($user, $document->branch_id);

        if (! $document instanceof StockTransfer) {
            return $source;
        }

        $destination = $access->canAccessBranch($user, $document->to_branch_id);

        return $viewing ? $source || $destination : $source && $destination;
    }
}

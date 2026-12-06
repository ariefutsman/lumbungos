<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Sales\Enums\SalesInvoiceKind;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;

/**
 * Dokumen penjualan (PRD 5): Owner, Admin, Akuntan, Kasir; dibatasi cabang dokumen.
 * Saldo awal piutang hanya Owner & Akuntan, sama seperti saldo awal akun (D-062).
 * Draft boleh diubah/dihapus; dokumen posted hanya bisa di-void (PRD 8).
 */
class SalesDocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::SalesView->value);
    }

    public function view(User $user, SalesInvoice|SalesReturn|Payment $document): bool
    {
        return $user->can(Permission::SalesView->value)
            && $this->openingAllowed($user, $document, Permission::JournalView)
            && $this->inBranch($user, $document);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::SalesCreate->value);
    }

    public function update(User $user, SalesInvoice|SalesReturn|Payment $document): bool
    {
        return $user->can(Permission::SalesCreate->value)
            && $document->isDraft()
            && $this->openingAllowed($user, $document, Permission::JournalCreate)
            && $this->inBranch($user, $document);
    }

    public function delete(User $user, SalesInvoice|SalesReturn|Payment $document): bool
    {
        return $this->update($user, $document);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function post(User $user, SalesInvoice|SalesReturn|Payment $document): bool
    {
        return $this->update($user, $document)
            && $user->can(Permission::SalesPost->value)
            && $this->openingAllowed($user, $document, Permission::JournalPost);
    }

    /**
     * Alokasikan sisa uang muka (kelebihan penerimaan atau retur) ke faktur lain (D-059).
     */
    public function applyDeposit(User $user, SalesReturn|Payment $document): bool
    {
        return $user->can(Permission::SalesPost->value)
            && $document->isPosted()
            && $document->deposit_remaining->isPositive()
            && $this->inBranch($user, $document);
    }

    /**
     * Void dokumen posted (PRD 5 & 8): Owner & Akuntan (`journal.void`). Aturan urutan diperiksa action domain (D-088).
     */
    public function void(User $user, SalesInvoice|SalesReturn|Payment $document): bool
    {
        return $user->can(Permission::JournalVoid->value)
            && $document->isPosted()
            && $this->inBranch($user, $document);
    }

    /**
     * Void alokasi uang muka dari dokumen ini ke faktur (D-089).
     */
    public function voidDeposit(User $user, SalesReturn|Payment $document): bool
    {
        return $user->can(Permission::JournalVoid->value)
            && $document->isPosted()
            && $document->depositAllocations()->exists()
            && $this->inBranch($user, $document);
    }

    public function viewAnyOpening(User $user): bool
    {
        return $user->can(Permission::SalesView->value) && $user->can(Permission::JournalView->value);
    }

    public function createOpening(User $user): bool
    {
        return $user->can(Permission::SalesCreate->value) && $user->can(Permission::JournalCreate->value);
    }

    private function openingAllowed(User $user, SalesInvoice|SalesReturn|Payment $document, Permission $permission): bool
    {
        if (! $document instanceof SalesInvoice || $document->kind !== SalesInvoiceKind::Opening) {
            return true;
        }

        // Melihat cukup journal.view (tetap berlaku di mode baca-saja); mengubah/posting butuh journal.create.
        return $permission === Permission::JournalView
            ? $user->can(Permission::JournalView->value)
            : $user->can(Permission::JournalCreate->value) && $user->can($permission->value);
    }

    private function inBranch(User $user, SalesInvoice|SalesReturn|Payment $document): bool
    {
        return app(BranchAccess::class)->canAccessBranch($user, $document->branch_id);
    }
}

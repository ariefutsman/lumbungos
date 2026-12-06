<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Purchasing\Enums\PurchaseInvoiceKind;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;

/**
 * Dokumen pembelian (PRD 5): Owner, Admin, Akuntan; dibatasi cabang dokumen. Kasir tidak punya akses.
 * Saldo awal utang hanya Owner & Akuntan, sama seperti saldo awal akun (D-076).
 * Draft boleh diubah/dihapus; dokumen posted hanya bisa di-void (PRD 8).
 */
class PurchaseDocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::PurchaseView->value);
    }

    public function view(User $user, PurchaseInvoice|PurchaseReturn|SupplierPayment $document): bool
    {
        return $user->can(Permission::PurchaseView->value)
            && $this->openingAllowed($user, $document, Permission::JournalView)
            && $this->inBranch($user, $document);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::PurchaseCreate->value);
    }

    public function update(User $user, PurchaseInvoice|PurchaseReturn|SupplierPayment $document): bool
    {
        return $user->can(Permission::PurchaseCreate->value)
            && $document->isDraft()
            && $this->openingAllowed($user, $document, Permission::JournalCreate)
            && $this->inBranch($user, $document);
    }

    public function delete(User $user, PurchaseInvoice|PurchaseReturn|SupplierPayment $document): bool
    {
        return $this->update($user, $document);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function post(User $user, PurchaseInvoice|PurchaseReturn|SupplierPayment $document): bool
    {
        return $this->update($user, $document)
            && $user->can(Permission::PurchasePost->value)
            && $this->openingAllowed($user, $document, Permission::JournalPost);
    }

    /**
     * Alokasikan sisa uang muka pembelian (kelebihan pembayaran atau retur) ke faktur lain.
     */
    public function applyDeposit(User $user, PurchaseReturn|SupplierPayment $document): bool
    {
        return $user->can(Permission::PurchasePost->value)
            && $document->isPosted()
            && $document->deposit_remaining->isPositive()
            && $this->inBranch($user, $document);
    }

    /**
     * Void dokumen posted (PRD 5 & 8): Owner & Akuntan (`journal.void`). Aturan urutan diperiksa action domain (D-088).
     */
    public function void(User $user, PurchaseInvoice|PurchaseReturn|SupplierPayment $document): bool
    {
        return $user->can(Permission::JournalVoid->value)
            && $document->isPosted()
            && $this->inBranch($user, $document);
    }

    /**
     * Void alokasi uang muka dari dokumen ini ke faktur (D-089).
     */
    public function voidDeposit(User $user, PurchaseReturn|SupplierPayment $document): bool
    {
        return $user->can(Permission::JournalVoid->value)
            && $document->isPosted()
            && $document->depositAllocations()->exists()
            && $this->inBranch($user, $document);
    }

    public function viewAnyOpening(User $user): bool
    {
        return $user->can(Permission::PurchaseView->value) && $user->can(Permission::JournalView->value);
    }

    public function createOpening(User $user): bool
    {
        return $user->can(Permission::PurchaseCreate->value) && $user->can(Permission::JournalCreate->value);
    }

    private function openingAllowed(User $user, PurchaseInvoice|PurchaseReturn|SupplierPayment $document, Permission $permission): bool
    {
        if (! $document instanceof PurchaseInvoice || $document->kind !== PurchaseInvoiceKind::Opening) {
            return true;
        }

        return $permission === Permission::JournalView
            ? $user->can(Permission::JournalView->value)
            : $user->can(Permission::JournalCreate->value) && $user->can($permission->value);
    }

    private function inBranch(User $user, PurchaseInvoice|PurchaseReturn|SupplierPayment $document): bool
    {
        return app(BranchAccess::class)->canAccessBranch($user, $document->branch_id);
    }
}

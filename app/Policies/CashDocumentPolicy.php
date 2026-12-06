<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\CashBank\Models\CashTransaction;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;

/**
 * Transaksi kas & bank (PRD 5): Owner, Admin, Akuntan, Kasir (cabang sendiri, D-083).
 * Lihat: cukup salah satu cabang dokumen. Ubah/hapus/posting: semua cabang dokumen (transfer antar cabang = kedua cabang).
 * Draft boleh diubah/dihapus; dokumen posted (termasuk pengembalian uang muka) hanya bisa di-void (PRD 8).
 */
class CashDocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::CashView->value);
    }

    public function view(User $user, CashTransaction $transaction): bool
    {
        $access = app(BranchAccess::class);

        return $user->can(Permission::CashView->value)
            && collect($transaction->branchIds())->contains(fn (int $id): bool => $access->canAccessBranch($user, $id));
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::CashCreate->value);
    }

    public function update(User $user, CashTransaction $transaction): bool
    {
        return $user->can(Permission::CashCreate->value)
            && $transaction->isDraft()
            && ! $transaction->isRefund()
            && $this->inAllBranches($user, $transaction);
    }

    public function delete(User $user, CashTransaction $transaction): bool
    {
        return $this->update($user, $transaction);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function post(User $user, CashTransaction $transaction): bool
    {
        return $this->update($user, $transaction) && $user->can(Permission::CashPost->value);
    }

    /**
     * Void kas posted (PRD 5 & 8): Owner & Akuntan (`journal.void`) yang mengakses semua cabang dokumen.
     */
    public function void(User $user, CashTransaction $transaction): bool
    {
        return $user->can(Permission::JournalVoid->value)
            && $transaction->isPosted()
            && $this->inAllBranches($user, $transaction);
    }

    /**
     * Kembalikan sisa uang muka pelanggan/supplier secara tunai (D-085). Dipanggil sebagai
     * `can('refundDeposit', [CashTransaction::class, $source])`.
     */
    public function refundDeposit(User $user, Payment|SalesReturn|PurchaseReturn $source): bool
    {
        return $user->can(Permission::CashCreate->value)
            && $user->can(Permission::CashPost->value)
            && $user->can('view', $source)
            && $source->status === SalesDocumentStatus::Posted
            && $source->deposit_remaining->isPositive()
            && app(BranchAccess::class)->canAccessBranch($user, $source->branch_id);
    }

    private function inAllBranches(User $user, CashTransaction $transaction): bool
    {
        $access = app(BranchAccess::class);

        return collect($transaction->branchIds())->every(fn (int $id): bool => $access->canAccessBranch($user, $id));
    }
}

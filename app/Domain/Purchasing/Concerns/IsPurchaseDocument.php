<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Concerns;

use App\Domain\Accounting\Models\Journal;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Shared\Concerns\Voidable;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Header dokumen pembelian: nomor (saat posting), cabang, supplier, status (draft/posted, sama dengan penjualan), jurnal, akses cabang.
 *
 * @mixin Model
 */
trait IsPurchaseDocument
{
    use Voidable;

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function isDraft(): bool
    {
        return $this->status === SalesDocumentStatus::Draft;
    }

    public function isPosted(): bool
    {
        return $this->status === SalesDocumentStatus::Posted;
    }

    public function displayNumber(): string
    {
        return $this->number ?? __('sales.draft_number', ['id' => $this->id]);
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function accessibleBy(Builder $query, User $user): void
    {
        $ids = app(BranchAccess::class)->branchIdsFor($user);

        if ($ids !== null) {
            $query->whereIn($query->qualifyColumn('branch_id'), $ids);
        }
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function posted(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), SalesDocumentStatus::Posted->value);
    }
}

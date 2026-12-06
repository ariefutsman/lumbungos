<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Inventory\Concerns\IsStockDocument;
use App\Domain\Inventory\Enums\StockDocumentStatus;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Warehouse;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Transfer stok antar gudang (ST, PRD 7.6). Gudang tujuan boleh di cabang lain.
 *
 * @property int $id
 * @property string|null $number
 * @property CarbonImmutable $date
 * @property int $branch_id
 * @property int $warehouse_id
 * @property int $to_branch_id
 * @property int $to_warehouse_id
 * @property string|null $notes
 * @property StockDocumentStatus $status
 * @property int|null $journal_id
 */
class StockTransfer extends Model
{
    use BelongsToCompany;
    use Blameable;
    use IsStockDocument;
    use LogsModelActivity;

    protected $fillable = [
        'date',
        'branch_id',
        'warehouse_id',
        'to_branch_id',
        'to_warehouse_id',
        'notes',
    ];

    protected $attributes = [
        'status' => 'draft',
    ];

    protected function casts(): array
    {
        return self::stockDocumentCasts();
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    public function isInterBranch(): bool
    {
        return $this->branch_id !== $this->to_branch_id;
    }

    /**
     * @return HasMany<StockTransferLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(StockTransferLine::class)->orderBy('line_no');
    }

    /**
     * @param  Builder<StockTransfer>  $query
     */
    #[Scope]
    protected function accessibleBy(Builder $query, User $user): void
    {
        $ids = app(BranchAccess::class)->branchIdsFor($user);

        // Transfer terlihat bila user boleh mengakses cabang asal atau cabang tujuan.
        if ($ids !== null) {
            $query->where(fn (Builder $inner) => $inner
                ->whereIn($query->qualifyColumn('branch_id'), $ids)
                ->orWhereIn($query->qualifyColumn('to_branch_id'), $ids));
        }
    }
}

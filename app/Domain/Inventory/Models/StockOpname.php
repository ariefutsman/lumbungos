<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Inventory\Concerns\IsStockDocument;
use App\Domain\Inventory\Enums\StockDocumentStatus;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Stok opname (OP, PRD 7.6): selisih hitung fisik vs stok sistem per tanggal opname.
 *
 * @property int $id
 * @property string|null $number
 * @property CarbonImmutable $date
 * @property int $branch_id
 * @property int $warehouse_id
 * @property string|null $notes
 * @property StockDocumentStatus $status
 * @property int|null $journal_id
 */
class StockOpname extends Model
{
    use BelongsToCompany;
    use Blameable;
    use IsStockDocument;
    use LogsModelActivity;

    protected $fillable = [
        'date',
        'branch_id',
        'warehouse_id',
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
     * @return HasMany<StockOpnameLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(StockOpnameLine::class)->orderBy('line_no');
    }

    /**
     * @param  Builder<StockOpname>  $query
     */
    #[Scope]
    protected function accessibleBy(Builder $query, User $user): void
    {
        $ids = app(BranchAccess::class)->branchIdsFor($user);

        if ($ids !== null) {
            $query->whereIn($query->qualifyColumn('branch_id'), $ids);
        }
    }
}

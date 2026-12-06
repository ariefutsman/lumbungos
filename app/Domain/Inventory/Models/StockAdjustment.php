<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Inventory\Concerns\IsStockDocument;
use App\Domain\Inventory\Enums\StockAdjustmentKind;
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
 * Penyesuaian stok (ADJ) atau saldo awal stok (PRD 7.6 & 7.8).
 *
 * @property int $id
 * @property string|null $number
 * @property CarbonImmutable $date
 * @property int $branch_id
 * @property int $warehouse_id
 * @property StockAdjustmentKind $kind
 * @property string|null $notes
 * @property StockDocumentStatus $status
 * @property int|null $journal_id
 */
class StockAdjustment extends Model
{
    use BelongsToCompany;
    use Blameable;
    use IsStockDocument;
    use LogsModelActivity;

    protected $fillable = [
        'date',
        'branch_id',
        'warehouse_id',
        'kind',
        'notes',
    ];

    protected $attributes = [
        'status' => 'draft',
    ];

    protected function casts(): array
    {
        return [
            ...self::stockDocumentCasts(),
            'kind' => StockAdjustmentKind::class,
        ];
    }

    /**
     * @return HasMany<StockAdjustmentLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(StockAdjustmentLine::class)->orderBy('line_no');
    }

    /**
     * @param  Builder<StockAdjustment>  $query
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
     * @param  Builder<StockAdjustment>  $query
     */
    #[Scope]
    protected function ofKind(Builder $query, StockAdjustmentKind $kind): void
    {
        $query->where($query->qualifyColumn('kind'), $kind->value);
    }
}

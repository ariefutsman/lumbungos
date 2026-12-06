<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;
use Database\Factories\WarehouseFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $company_id
 * @property int $branch_id
 * @property string $code
 * @property string $name
 * @property bool $is_active
 */
#[UseFactory(WarehouseFactory::class)]
class Warehouse extends Model
{
    use BelongsToCompany;
    use Blameable;
    /** @use HasFactory<WarehouseFactory> */
    use HasFactory;

    use LogsModelActivity;

    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'branch_id',
        'code',
        'name',
        'address',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Gudang di cabang yang boleh diakses user.
     *
     * @param  Builder<Warehouse>  $query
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

<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;
use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $company_id
 * @property string $code
 * @property string $name
 * @property bool $is_active
 */
#[UseFactory(BranchFactory::class)]
class Branch extends Model
{
    use BelongsToCompany;
    use Blameable;
    /** @use HasFactory<BranchFactory> */
    use HasFactory;

    use LogsModelActivity;

    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'address',
        'phone',
        'npwp',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Warehouse, $this>
     */
    public function warehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot(['company_id'])
            ->withTimestamps();
    }

    /**
     * Hanya cabang yang boleh diakses user (PRD 5: pembatasan cabang).
     *
     * @param  Builder<Branch>  $query
     */
    #[Scope]
    protected function accessibleBy(Builder $query, User $user): void
    {
        $ids = app(BranchAccess::class)->branchIdsFor($user);

        if ($ids !== null) {
            $query->whereKey($ids);
        }
    }

    /**
     * @param  Builder<Branch>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true);
    }
}

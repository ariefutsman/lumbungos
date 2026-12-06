<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Satuan (PCS, BOX, KG, ...) per perusahaan (PRD 7.1).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property bool $is_active
 */
class Unit extends Model
{
    use BelongsToCompany;
    use Blameable;
    use LogsModelActivity;
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'is_active',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function label(): string
    {
        return "{$this->code} · {$this->name}";
    }

    public function isUsed(): bool
    {
        return Product::query()->withTrashed()->where('base_unit_id', $this->id)->exists()
            || ProductUnit::query()->where('unit_id', $this->id)->exists();
    }

    /**
     * @param  Builder<Unit>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true);
    }
}

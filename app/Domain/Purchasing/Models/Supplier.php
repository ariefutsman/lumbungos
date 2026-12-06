<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Supplier (PRD 7.1).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property int $payment_term_days
 * @property bool $is_pkp
 * @property bool $is_active
 */
class Supplier extends Model
{
    use BelongsToCompany;
    use Blameable;
    use LogsModelActivity;
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'npwp',
        'address',
        'contact_person',
        'phone',
        'email',
        'payment_term_days',
        'is_pkp',
        'is_active',
        'notes',
    ];

    protected $attributes = [
        'payment_term_days' => 0,
        'is_pkp' => false,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'payment_term_days' => 'integer',
            'is_pkp' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function label(): string
    {
        return "{$this->code} · {$this->name}";
    }

    /**
     * @param  Builder<Supplier>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true);
    }
}

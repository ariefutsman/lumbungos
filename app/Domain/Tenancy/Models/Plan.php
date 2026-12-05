<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Paket langganan platform (bukan data perusahaan, tanpa company_id).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property Money $price
 * @property int $duration_days
 * @property bool $is_trial
 * @property int|null $max_branches
 * @property int|null $max_warehouses
 * @property int|null $max_users
 * @property list<string> $features
 * @property bool $is_active
 */
#[UseFactory(PlanFactory::class)]
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    use SoftDeletes;

    public const TRIAL_CODE = 'uji-coba';

    protected $fillable = [
        'code',
        'name',
        'description',
        'price',
        'duration_days',
        'is_trial',
        'max_branches',
        'max_warehouses',
        'max_users',
        'features',
        'is_active',
        'sort_order',
    ];

    protected $attributes = [
        'features' => '[]',
    ];

    protected function casts(): array
    {
        return [
            'price' => MoneyCast::class,
            'duration_days' => 'integer',
            'is_trial' => 'boolean',
            'max_branches' => 'integer',
            'max_warehouses' => 'integer',
            'max_users' => 'integer',
            'features' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }
}

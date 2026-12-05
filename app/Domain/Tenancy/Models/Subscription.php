<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Domain\Tenancy\Concerns\Blameable;
use App\Domain\Tenancy\Enums\SubscriptionStatus;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Langganan perusahaan. Data platform yang dikelola Super Admin; dibaca perusahaan lewat relasi Company.
 *
 * @property int $id
 * @property int $company_id
 * @property int $plan_id
 * @property SubscriptionStatus $status
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property Money $price
 * @property-read Plan $plan
 * @property-read Company $company
 */
class Subscription extends Model
{
    use Blameable;

    protected $fillable = [
        'company_id',
        'plan_id',
        'status',
        'starts_on',
        'ends_on',
        'price',
        'paid_at',
        'payment_reference',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'price' => MoneyCast::class,
            'paid_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * Langganan yang memberi akses pada tanggal tertentu (status bukan dibatalkan dan tanggal di dalam masa berlaku).
     *
     * @param  Builder<Subscription>  $query
     */
    #[Scope]
    protected function coveringDate(Builder $query, CarbonInterface $date): void
    {
        $day = $date->toDateString();

        $query->where('status', '!=', SubscriptionStatus::Cancelled->value)
            ->whereDate('starts_on', '<=', $day)
            ->whereDate('ends_on', '>=', $day);
    }

    public function covers(CarbonInterface $date): bool
    {
        return $this->status->grantsAccess()
            && $this->starts_on->startOfDay()->lessThanOrEqualTo($date)
            && $this->ends_on->endOfDay()->greaterThanOrEqualTo($date);
    }
}

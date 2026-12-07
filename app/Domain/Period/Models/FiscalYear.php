<?php

declare(strict_types=1);

namespace App\Domain\Period\Models;

use App\Domain\Accounting\Models\Journal;
use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property PeriodStatus $status
 * @property CarbonImmutable|null $closed_at
 * @property int|null $closed_by
 * @property CarbonImmutable|null $reopened_at
 * @property int|null $reopened_by
 * @property string|null $reopen_reason
 * @property int|null $closing_journal_id
 */
class FiscalYear extends Model
{
    use BelongsToCompany;
    use Blameable;
    use LogsModelActivity;

    protected $fillable = [
        'company_id',
        'name',
        'starts_on',
        'ends_on',
        'status',
    ];

    protected $attributes = [
        'status' => 'open',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'status' => PeriodStatus::class,
            'closed_at' => 'immutable_datetime',
            'reopened_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<Period, $this>
     */
    public function periods(): HasMany
    {
        return $this->hasMany(Period::class)->orderBy('number');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reopener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    public function isClosed(): bool
    {
        return $this->status === PeriodStatus::Closed;
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function closingJournal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'closing_journal_id');
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Period\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use App\Models\User;
use App\Support\Formatting\TanggalIndonesia;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Periode bulanan (PRD 11.1). Periode tertutup menolak transaksi baru/ubah/batal.
 *
 * @property int $id
 * @property int $fiscal_year_id
 * @property int $number
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property PeriodStatus $status
 * @property CarbonImmutable|null $closed_at
 * @property int|null $closed_by
 * @property CarbonImmutable|null $reopened_at
 * @property int|null $reopened_by
 * @property string|null $reopen_reason
 */
class Period extends Model
{
    use BelongsToCompany;
    use Blameable;
    use LogsModelActivity;

    protected $fillable = [
        'company_id',
        'fiscal_year_id',
        'number',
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
            'number' => 'integer',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'status' => PeriodStatus::class,
            'closed_at' => 'immutable_datetime',
            'reopened_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<FiscalYear, $this>
     */
    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function isOpen(): bool
    {
        return $this->status === PeriodStatus::Open;
    }

    public function label(): string
    {
        return TanggalIndonesia::period($this->starts_on);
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
     * @return HasMany<PeriodBalance, $this>
     */
    public function balances(): HasMany
    {
        return $this->hasMany(PeriodBalance::class);
    }
}

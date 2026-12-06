<?php

declare(strict_types=1);

namespace App\Domain\Period\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use App\Support\Formatting\TanggalIndonesia;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Periode bulanan (PRD 11.1). Periode tertutup menolak transaksi baru/ubah/batal.
 *
 * @property int $id
 * @property int $fiscal_year_id
 * @property int $number
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property PeriodStatus $status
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
}

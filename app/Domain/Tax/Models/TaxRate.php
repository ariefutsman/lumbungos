<?php

declare(strict_types=1);

namespace App\Domain\Tax\Models;

use App\Domain\Accounting\Models\Account;
use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Tax\DTOs\TaxRateData;
use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Tarif pajak per perusahaan (PRD 9.2). `rate` dalam persen; pengali DPP berupa pecahan (mis. 11/12).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property TaxType $type
 * @property string $rate
 * @property int $dpp_multiplier_numerator
 * @property int $dpp_multiplier_denominator
 * @property int|null $account_id
 * @property CarbonImmutable|null $valid_from
 * @property CarbonImmutable|null $valid_until
 * @property bool $is_active
 */
class TaxRate extends Model
{
    use BelongsToCompany;
    use Blameable;
    use LogsModelActivity;
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'type',
        'rate',
        'dpp_multiplier_numerator',
        'dpp_multiplier_denominator',
        'account_id',
        'valid_from',
        'valid_until',
        'is_active',
        'description',
    ];

    protected $attributes = [
        'dpp_multiplier_numerator' => 1,
        'dpp_multiplier_denominator' => 1,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'type' => TaxType::class,
            'rate' => 'decimal:4',
            'dpp_multiplier_numerator' => 'integer',
            'dpp_multiplier_denominator' => 'integer',
            'valid_from' => 'immutable_date',
            'valid_until' => 'immutable_date',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function toData(): TaxRateData
    {
        return TaxRateData::fromModel($this);
    }

    public function label(): string
    {
        return "{$this->code} · {$this->name}";
    }

    /**
     * Tarif × pengali DPP dalam persen untuk tampilan, mis. "11%" atau "0,5%".
     */
    public function effectiveRateLabel(): string
    {
        $percent = $this->toData()->effectiveFactor()->multipliedBy(100)->toScale(4, RoundingMode::HalfUp)->stripTrailingZeros();

        return str_replace('.', ',', (string) $percent).'%';
    }

    public function rateLabel(): string
    {
        return str_replace('.', ',', (string) BigDecimal::of((string) $this->rate)->stripTrailingZeros()).'%';
    }

    public function multiplierLabel(): string
    {
        return $this->dpp_multiplier_numerator === $this->dpp_multiplier_denominator
            ? '1'
            : "{$this->dpp_multiplier_numerator}/{$this->dpp_multiplier_denominator}";
    }

    /**
     * Tarif aktif yang berlaku pada tanggal tertentu.
     *
     * @param  Builder<TaxRate>  $query
     */
    #[Scope]
    protected function effectiveOn(Builder $query, DateTimeInterface $date): void
    {
        $day = CarbonImmutable::instance($date)->toDateString();

        $query->where($query->qualifyColumn('is_active'), true)
            ->where(fn (Builder $inner) => $inner->whereNull($query->qualifyColumn('valid_from'))->orWhere($query->qualifyColumn('valid_from'), '<=', $day))
            ->where(fn (Builder $inner) => $inner->whereNull($query->qualifyColumn('valid_until'))->orWhere($query->qualifyColumn('valid_until'), '>=', $day));
    }

    /**
     * @param  Builder<TaxRate>  $query
     */
    #[Scope]
    protected function ofType(Builder $query, TaxType $type): void
    {
        $query->where($query->qualifyColumn('type'), $type->value);
    }
}

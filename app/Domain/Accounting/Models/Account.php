<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\AccountType;
use App\Domain\Accounting\Enums\CashFlowCategory;
use App\Domain\Accounting\Enums\NormalBalance;
use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Akun bagan akun (PRD 6.2). Hanya akun detail yang bisa dipakai di jurnal.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $parent_id
 * @property string $code
 * @property string $name
 * @property AccountType $type
 * @property NormalBalance $normal_balance
 * @property bool $is_header
 * @property bool $is_system
 * @property bool $is_active
 * @property bool $is_cash_bank
 * @property CashFlowCategory $cash_flow_category
 */
class Account extends Model
{
    use BelongsToCompany;
    use Blameable;
    use LogsModelActivity;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'parent_id',
        'code',
        'name',
        'type',
        'normal_balance',
        'is_header',
        'is_system',
        'is_active',
        'is_cash_bank',
        'cash_flow_category',
        'description',
    ];

    protected $attributes = [
        'is_header' => false,
        'is_system' => false,
        'is_active' => true,
        'is_cash_bank' => false,
    ];

    protected function casts(): array
    {
        return [
            'type' => AccountType::class,
            'normal_balance' => NormalBalance::class,
            'is_header' => 'boolean',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'is_cash_bank' => 'boolean',
            'cash_flow_category' => CashFlowCategory::class,
        ];
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Account, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return HasMany<JournalLine, $this>
     */
    public function journalLines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /**
     * @return HasMany<AccountMapping, $this>
     */
    public function mappings(): HasMany
    {
        return $this->hasMany(AccountMapping::class);
    }

    public function hasJournalLines(): bool
    {
        return $this->journalLines()->exists();
    }

    public function label(): string
    {
        return "{$this->code} · {$this->name}";
    }

    /**
     * Akun detail aktif yang boleh dipakai di jurnal baru.
     *
     * @param  Builder<Account>  $query
     */
    #[Scope]
    protected function postable(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_header'), false)
            ->where($query->qualifyColumn('is_active'), true);
    }

    /**
     * @param  Builder<Account>  $query
     */
    #[Scope]
    protected function headers(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_header'), true);
    }
}

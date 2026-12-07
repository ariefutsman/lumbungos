<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Period\Models\Period;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Jurnal (PRD 6.1). Perubahan status hanya lewat JournalService; jurnal posted/void dikunci juga oleh trigger database.
 *
 * @property int $id
 * @property int $company_id
 * @property int $branch_id
 * @property int|null $period_id
 * @property string|null $number
 * @property CarbonImmutable $date
 * @property string $description
 * @property string|null $reference
 * @property JournalOrigin $origin
 * @property JournalStatus $status
 * @property Money $total_amount
 * @property CarbonImmutable|null $posted_at
 * @property int|null $posted_by
 * @property int|null $reversed_journal_id
 * @property CarbonImmutable|null $voided_at
 * @property string|null $void_reason
 */
class Journal extends Model
{
    use BelongsToCompany;
    use Blameable;
    use LogsModelActivity;

    protected $fillable = [
        'company_id',
        'branch_id',
        'date',
        'description',
        'reference',
        'origin',
        'source_type',
        'source_id',
    ];

    protected $attributes = [
        'status' => 'draft',
        'total_amount' => '0',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'origin' => JournalOrigin::class,
            'status' => JournalStatus::class,
            'total_amount' => MoneyCast::class,
            'posted_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<JournalLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('line_no');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Period, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * Pada jurnal pembalik: jurnal asli yang dibalik.
     *
     * @return BelongsTo<Journal, $this>
     */
    public function reversedJournal(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_journal_id');
    }

    /**
     * Pada jurnal yang di-void: jurnal pembaliknya.
     *
     * @return HasOne<Journal, $this>
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversed_journal_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function isDraft(): bool
    {
        return $this->status === JournalStatus::Draft;
    }

    public function isPosted(): bool
    {
        return $this->status === JournalStatus::Posted;
    }

    public function isVoid(): bool
    {
        return $this->status === JournalStatus::Void;
    }

    public function isEditable(): bool
    {
        return $this->isDraft() && $this->origin === JournalOrigin::Manual;
    }

    public function isDeletable(): bool
    {
        return $this->isDraft() && $this->origin->isDeletableDraft();
    }

    /**
     * Jurnal yang masuk buku besar (posted dan void; void dinetralkan oleh pembaliknya).
     *
     * @param  Builder<Journal>  $query
     */
    #[Scope]
    protected function inLedger(Builder $query): void
    {
        $query->whereIn($query->qualifyColumn('status'), JournalStatus::ledgerValues());
    }

    /**
     * Jurnal di cabang yang boleh diakses user (PRD 5).
     *
     * @param  Builder<Journal>  $query
     */
    #[Scope]
    protected function accessibleBy(Builder $query, User $user): void
    {
        $ids = app(BranchAccess::class)->branchIdsFor($user);

        if ($ids !== null) {
            $query->whereIn($query->qualifyColumn('branch_id'), $ids);
        }
    }
}

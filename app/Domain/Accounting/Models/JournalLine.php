<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Models;

use App\Domain\CashBank\Models\BankStatementLine;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Models\Branch;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property int $account_id
 * @property int $branch_id
 * @property CarbonImmutable $date
 * @property int $line_no
 * @property Money $debit
 * @property Money $credit
 * @property string|null $memo
 */
class JournalLine extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'journal_id',
        'account_id',
        'branch_id',
        'date',
        'line_no',
        'debit',
        'credit',
        'memo',
        'partner_type',
        'partner_id',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'debit' => MoneyCast::class,
            'credit' => MoneyCast::class,
        ];
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function partner(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Baris mutasi bank yang dicocokkan ke baris jurnal ini (PRD 10.2).
     *
     * @return HasOne<BankStatementLine, $this>
     */
    public function bankStatementLine(): HasOne
    {
        return $this->hasOne(BankStatementLine::class);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Models;

use App\Domain\Accounting\Models\JournalLine;
use App\Domain\CashBank\Enums\BankLineStatus;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Models\User;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Satu baris mutasi bank. `amount_in` = uang masuk ke rekening (debit akun bank di buku), `amount_out` = uang keluar.
 *
 * @property int $id
 * @property int $bank_statement_id
 * @property int $cash_bank_account_id
 * @property int $row_number
 * @property CarbonImmutable $date
 * @property string $description
 * @property Money $amount_in
 * @property Money $amount_out
 * @property Money|null $balance
 * @property string $hash
 * @property BankLineStatus $status
 * @property int|null $journal_line_id
 * @property string|null $source_type
 * @property int|null $source_id
 * @property int|null $matched_by
 * @property CarbonImmutable|null $matched_at
 * @property-read BankStatement $statement
 * @property-read CashBankAccount $cashBankAccount
 * @property-read JournalLine|null $journalLine
 */
class BankStatementLine extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'bank_statement_id',
        'cash_bank_account_id',
        'row_number',
        'date',
        'description',
        'amount_in',
        'amount_out',
        'balance',
        'hash',
        'status',
        'journal_line_id',
        'source_type',
        'source_id',
        'matched_by',
        'matched_at',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'amount_in' => MoneyCast::class,
            'amount_out' => MoneyCast::class,
            'balance' => MoneyCast::class,
            'status' => BankLineStatus::class,
            'matched_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<BankStatement, $this>
     */
    public function statement(): BelongsTo
    {
        return $this->belongsTo(BankStatement::class, 'bank_statement_id');
    }

    /**
     * @return BelongsTo<CashBankAccount, $this>
     */
    public function cashBankAccount(): BelongsTo
    {
        return $this->belongsTo(CashBankAccount::class)->withTrashed();
    }

    /**
     * @return BelongsTo<JournalLine, $this>
     */
    public function journalLine(): BelongsTo
    {
        return $this->belongsTo(JournalLine::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function matcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_by');
    }

    public function isIncoming(): bool
    {
        return $this->amount_in->isPositive();
    }

    /**
     * Nominal positif sesuai arah.
     */
    public function amount(): Money
    {
        return $this->isIncoming() ? $this->amount_in : $this->amount_out;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use App\Models\User;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rekonsiliasi bank yang sudah seimbang (D-096): disimpan hanya bila selisihnya nol.
 *
 * @property int $id
 * @property int $cash_bank_account_id
 * @property CarbonImmutable $date
 * @property Money $bank_balance
 * @property Money $book_balance
 * @property Money $bank_only_in
 * @property Money $bank_only_out
 * @property Money $book_only_in
 * @property Money $book_only_out
 * @property Money $difference
 * @property string|null $notes
 * @property int|null $created_by
 * @property-read CashBankAccount $cashBankAccount
 */
class BankReconciliation extends Model
{
    use BelongsToCompany;
    use Blameable;
    use LogsModelActivity;

    public const MONEY = ['bank_balance', 'book_balance', 'bank_only_in', 'bank_only_out', 'book_only_in', 'book_only_out', 'difference'];

    protected $fillable = ['cash_bank_account_id', 'date', ...self::MONEY, 'notes'];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            ...array_fill_keys(self::MONEY, MoneyCast::class),
        ];
    }

    /**
     * @return BelongsTo<CashBankAccount, $this>
     */
    public function cashBankAccount(): BelongsTo
    {
        return $this->belongsTo(CashBankAccount::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

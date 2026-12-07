<?php

declare(strict_types=1);

namespace App\Domain\Period\Models;

use App\Domain\Accounting\Models\Account;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Models\Branch;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Snapshot saldo per akun per cabang saat periode ditutup (PRD 11.2): mutasi debit/kredit periode itu
 * dan saldo akhir kumulatif (debit − kredit). Dihapus saat periode dibuka kembali.
 *
 * @property int $id
 * @property int $period_id
 * @property int $branch_id
 * @property int $account_id
 * @property Money $debit
 * @property Money $credit
 * @property Money $closing_balance
 */
class PeriodBalance extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'period_id',
        'branch_id',
        'account_id',
        'debit',
        'credit',
        'closing_balance',
    ];

    protected function casts(): array
    {
        return [
            'debit' => MoneyCast::class,
            'credit' => MoneyCast::class,
            'closing_balance' => MoneyCast::class,
        ];
    }

    /**
     * @return BelongsTo<Period, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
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
}

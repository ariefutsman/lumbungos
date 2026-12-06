<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Models;

use App\Domain\Accounting\Models\Account;
use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\CashBank\Enums\CashBankType;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Detail rekening kas/bank untuk akun COA `is_cash_bank` (PRD 7.1). Nama & status aktif mengikuti akun COA.
 *
 * @property int $id
 * @property int $account_id
 * @property CashBankType $type
 * @property string|null $bank_name
 * @property string|null $account_number
 * @property string|null $account_holder
 * @property int|null $branch_id
 * @property-read Account $account
 */
class CashBankAccount extends Model
{
    use BelongsToCompany;
    use Blameable;
    use LogsModelActivity;
    use SoftDeletes;

    protected $fillable = [
        'account_id',
        'type',
        'bank_name',
        'account_number',
        'account_holder',
        'branch_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'type' => CashBankType::class,
        ];
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function label(): string
    {
        return $this->account->label();
    }

    /**
     * Rekening tanpa cabang (dipakai bersama) atau di cabang yang boleh diakses user.
     *
     * @param  Builder<CashBankAccount>  $query
     */
    #[Scope]
    protected function accessibleBy(Builder $query, User $user): void
    {
        $ids = app(BranchAccess::class)->branchIdsFor($user);

        if ($ids !== null) {
            $query->where(fn (Builder $inner) => $inner
                ->whereNull($query->qualifyColumn('branch_id'))
                ->orWhereIn($query->qualifyColumn('branch_id'), $ids));
        }
    }
}

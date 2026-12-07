<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu file mutasi bank yang diimpor ke satu rekening (PRD 10.2).
 *
 * @property int $id
 * @property int $cash_bank_account_id
 * @property int|null $bank_import_profile_id
 * @property string $file_name
 * @property string $file_path
 * @property CarbonImmutable|null $period_start
 * @property CarbonImmutable|null $period_end
 * @property int $lines_count
 * @property int $duplicates_count
 * @property int $matched_count
 * @property int|null $created_by
 * @property-read CashBankAccount $cashBankAccount
 */
class BankStatement extends Model
{
    use BelongsToCompany;
    use Blameable;
    use LogsModelActivity;

    protected $fillable = [
        'cash_bank_account_id',
        'bank_import_profile_id',
        'file_name',
        'file_path',
        'period_start',
        'period_end',
        'lines_count',
        'duplicates_count',
        'matched_count',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'immutable_date',
            'period_end' => 'immutable_date',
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
     * @return BelongsTo<BankImportProfile, $this>
     */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(BankImportProfile::class, 'bank_import_profile_id');
    }

    /**
     * @return HasMany<BankStatementLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function refreshCounts(): void
    {
        $this->forceFill([
            'lines_count' => $this->lines()->count(),
            'matched_count' => $this->lines()->whereIn('status', ['matched', 'created'])->count(),
        ])->save();
    }
}

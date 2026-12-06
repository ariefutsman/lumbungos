<?php

declare(strict_types=1);

namespace App\Domain\Sales\Models;

use App\Domain\Accounting\Models\Account;
use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Pelanggan (PRD 7.1). `credit_limit` kosong = tanpa batas.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property Money|null $credit_limit
 * @property int $payment_term_days
 * @property bool $is_pkp
 * @property int|null $receivable_account_id
 * @property bool $is_active
 */
class Customer extends Model
{
    use BelongsToCompany;
    use Blameable;
    use LogsModelActivity;
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'npwp',
        'nik',
        'address',
        'phone',
        'email',
        'credit_limit',
        'payment_term_days',
        'is_pkp',
        'receivable_account_id',
        'is_active',
        'notes',
    ];

    protected $attributes = [
        'payment_term_days' => 0,
        'is_pkp' => false,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'credit_limit' => MoneyCast::class,
            'payment_term_days' => 'integer',
            'is_pkp' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function receivableAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'receivable_account_id');
    }

    public function label(): string
    {
        return "{$this->code} · {$this->name}";
    }

    /**
     * @param  Builder<Customer>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true);
    }
}

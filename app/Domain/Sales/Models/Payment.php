<?php

declare(strict_types=1);

namespace App\Domain\Sales\Models;

use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Sales\Concerns\IsSalesDocument;
use App\Domain\Sales\Enums\PaymentType;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Penerimaan pembayaran pelanggan (RCV, PRD 7.2). Pembayaran ke supplier (`pay`) di Fase 6.
 *
 * @property int $id
 * @property PaymentType $type
 * @property string|null $number
 * @property CarbonImmutable $date
 * @property int $branch_id
 * @property int|null $customer_id
 * @property int $cash_bank_account_id
 * @property Money $amount
 * @property Money $withholding_total
 * @property Money $allocated_total
 * @property Money $deposit_amount
 * @property Money $deposit_remaining
 * @property SalesDocumentStatus $status
 * @property int|null $journal_id
 */
class Payment extends Model
{
    use BelongsToCompany;
    use Blameable;
    use IsSalesDocument;

    protected $fillable = [
        'type',
        'date',
        'branch_id',
        'customer_id',
        'cash_bank_account_id',
        'amount',
        'reference',
        'notes',
    ];

    protected $attributes = [
        'status' => 'draft',
        'withholding_total' => '0.00',
        'allocated_total' => '0.00',
        'deposit_amount' => '0.00',
        'deposit_remaining' => '0.00',
    ];

    protected function casts(): array
    {
        return [
            'type' => PaymentType::class,
            'date' => 'immutable_date',
            'status' => SalesDocumentStatus::class,
            'posted_at' => 'datetime',
            ...array_fill_keys(['amount', 'withholding_total', 'allocated_total', 'deposit_amount', 'deposit_remaining'], MoneyCast::class),
        ];
    }

    /**
     * @return HasMany<PaymentAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<CashBankAccount, $this>
     */
    public function cashBankAccount(): BelongsTo
    {
        return $this->belongsTo(CashBankAccount::class)->withTrashed();
    }

    /**
     * @param  Builder<Payment>  $query
     */
    #[Scope]
    protected function receipts(Builder $query): void
    {
        $query->where($query->qualifyColumn('type'), PaymentType::Receive->value);
    }
}

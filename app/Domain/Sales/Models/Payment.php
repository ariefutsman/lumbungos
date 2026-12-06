<?php

declare(strict_types=1);

namespace App\Domain\Sales\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Sales\Concerns\IsSalesDocument;
use App\Domain\Sales\Enums\AllocationKind;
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
 * Penerimaan pembayaran pelanggan (RCV, PRD 7.2). Pembayaran ke supplier (PAY, PRD 7.3) memakai tabel yang sama dengan `type = pay` dan `supplier_id`.
 *
 * @property int $id
 * @property PaymentType $type
 * @property string|null $number
 * @property CarbonImmutable $date
 * @property int $branch_id
 * @property int|null $customer_id
 * @property int|null $supplier_id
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
    use LogsModelActivity;

    protected $fillable = [
        'type',
        'date',
        'branch_id',
        'customer_id',
        'supplier_id',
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
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    /**
     * Mitra pembayaran: pelanggan (penerimaan) atau supplier (pembayaran).
     */
    public function partner(): Customer|Supplier|null
    {
        return $this->type === PaymentType::Pay ? $this->supplier : $this->customer;
    }

    /**
     * @param  Builder<Payment>  $query
     */
    #[Scope]
    protected function supplierPayments(Builder $query): void
    {
        $query->where($query->qualifyColumn('type'), PaymentType::Pay->value);
    }

    /**
     * @param  Builder<Payment>  $query
     */
    #[Scope]
    protected function receipts(Builder $query): void
    {
        $query->where($query->qualifyColumn('type'), PaymentType::Receive->value);
    }

    /**
     * Alokasi uang muka dari dokumen ini ke faktur yang masih berlaku (bisa di-void, D-089).
     *
     * @return HasMany<PaymentAllocation, $this>
     */
    public function depositAllocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'payment_id')
            ->where('kind', AllocationKind::Deposit->value)
            ->where('is_posted', true)
            ->orderBy('id');
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Sales\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Sales\Concerns\IsSalesDocument;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Enums\SalesInvoiceKind;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use App\Domain\Tenancy\Models\Warehouse;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Faktur penjualan (INV, PRD 7.2): kredit, tunai, atau saldo awal piutang.
 *
 * @property int $id
 * @property string|null $number
 * @property SalesInvoiceKind $kind
 * @property CarbonImmutable $date
 * @property CarbonImmutable $due_date
 * @property int $branch_id
 * @property int|null $warehouse_id
 * @property int $customer_id
 * @property int $payment_term_days
 * @property int|null $cash_bank_account_id
 * @property bool $prices_include_vat
 * @property int|null $vat_rate_id
 * @property int|null $withholding_rate_id
 * @property Money $subtotal
 * @property Money $line_discount
 * @property Money $document_discount
 * @property Money $dpp
 * @property Money $vat_base
 * @property Money $vat
 * @property Money $withholding_base
 * @property Money $withholding
 * @property Money $total
 * @property Money $amount_paid
 * @property Money $amount_returned
 * @property Money $amount_due
 * @property PaymentStatus $payment_status
 * @property SalesDocumentStatus $status
 * @property int|null $journal_id
 */
class SalesInvoice extends Model
{
    use BelongsToCompany;
    use Blameable;
    use IsSalesDocument;
    use LogsModelActivity;

    public const MONEY = ['subtotal', 'line_discount', 'document_discount', 'dpp', 'vat_base', 'vat', 'withholding_base', 'withholding', 'total'];

    protected $fillable = [
        'kind',
        'date',
        'due_date',
        'branch_id',
        'warehouse_id',
        'customer_id',
        'payment_term_days',
        'cash_bank_account_id',
        'prices_include_vat',
        'vat_rate_id',
        'withholding_rate_id',
        'reference',
        'tax_invoice_number',
        'tax_invoice_date',
        'notes',
        'subtotal',
        'line_discount',
        'document_discount',
        'dpp',
        'vat_base',
        'vat',
        'withholding_base',
        'withholding',
        'total',
    ];

    protected $attributes = [
        'status' => 'draft',
        'payment_status' => 'unpaid',
        'amount_paid' => '0.00',
        'amount_returned' => '0.00',
        'amount_due' => '0.00',
    ];

    protected function casts(): array
    {
        return [
            'kind' => SalesInvoiceKind::class,
            'date' => 'immutable_date',
            'due_date' => 'immutable_date',
            'tax_invoice_date' => 'immutable_date',
            'prices_include_vat' => 'boolean',
            'status' => SalesDocumentStatus::class,
            'payment_status' => PaymentStatus::class,
            'posted_at' => 'datetime',
            'amount_paid' => MoneyCast::class,
            'amount_returned' => MoneyCast::class,
            'amount_due' => MoneyCast::class,
            ...array_fill_keys(self::MONEY, MoneyCast::class),
        ];
    }

    /**
     * @return HasMany<SalesInvoiceLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SalesInvoiceLine::class)->orderBy('line_no');
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    /**
     * @return BelongsTo<CashBankAccount, $this>
     */
    public function cashBankAccount(): BelongsTo
    {
        return $this->belongsTo(CashBankAccount::class)->withTrashed();
    }

    /**
     * @return BelongsTo<TaxRate, $this>
     */
    public function vatRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class, 'vat_rate_id')->withTrashed();
    }

    /**
     * @return BelongsTo<TaxRate, $this>
     */
    public function withholdingRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class, 'withholding_rate_id')->withTrashed();
    }

    /**
     * @return HasMany<PaymentAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'invoice_id')->where('invoice_type', $this->getMorphClass());
    }

    /**
     * @return HasMany<SalesReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(SalesReturn::class);
    }

    /**
     * @return MorphMany<DocumentTax, $this>
     */
    public function taxes(): MorphMany
    {
        return $this->morphMany(DocumentTax::class, 'taxable');
    }

    public function isOverdue(?DateTimeInterface $today = null): bool
    {
        $today = CarbonImmutable::instance($today ?? now())->startOfDay();

        return $this->isPosted() && $this->amount_due->isPositive() && $this->due_date->lessThan($today);
    }

    /**
     * Sisa PPh yang belum dicatat dari perkiraan di faktur (default isian di penerimaan pembayaran).
     */
    public function remainingWithholding(): Money
    {
        $recorded = Money::sum($this->allocations()->get()->map(fn (PaymentAllocation $allocation): Money => $allocation->withholding));
        $remaining = $this->withholding->minus($recorded);

        if ($remaining->isNegative()) {
            return Money::zero();
        }

        return $remaining->isGreaterThan($this->amount_due) ? $this->amount_due : $remaining;
    }
}

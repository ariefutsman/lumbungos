<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Models;

use App\Domain\Accounting\Models\Journal;
use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\CashBank\Enums\CashTransactionType;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\DocumentTax;
use App\Domain\Shared\Concerns\Voidable;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Transaksi kas & bank (PRD 7.4): kas masuk (CI), kas keluar (CO), transfer (TRF).
 * Resource & policy memakai subclass per jenis (CashIn, CashOut, CashTransfer) yang tersaring `type`.
 *
 * @property int $id
 * @property int $company_id
 * @property string|null $number
 * @property CashTransactionType $type
 * @property CarbonImmutable $date
 * @property int $branch_id
 * @property int $cash_bank_account_id
 * @property int|null $to_branch_id
 * @property int|null $to_cash_bank_account_id
 * @property int|null $customer_id
 * @property int|null $supplier_id
 * @property string|null $counterparty
 * @property string|null $reference
 * @property string|null $notes
 * @property bool $prices_include_vat
 * @property int|null $vat_rate_id
 * @property int|null $withholding_rate_id
 * @property bool $vat_capitalized
 * @property Money $subtotal
 * @property Money $dpp
 * @property Money $vat_base
 * @property Money $vat
 * @property Money $withholding_base
 * @property Money $withholding
 * @property Money $fee
 * @property Money $amount
 * @property string|null $source_type
 * @property int|null $source_id
 * @property SalesDocumentStatus $status
 * @property int|null $journal_id
 * @property-read Branch $branch
 * @property-read CashBankAccount $cashBankAccount
 * @property-read CashBankAccount|null $toCashBankAccount
 */
class CashTransaction extends Model
{
    use BelongsToCompany;
    use Blameable;
    use LogsModelActivity;
    use Voidable;

    protected $table = 'cash_transactions';

    public const MONEY = ['subtotal', 'dpp', 'vat_base', 'vat', 'withholding_base', 'withholding', 'fee', 'amount'];

    protected $fillable = [
        'type',
        'date',
        'branch_id',
        'cash_bank_account_id',
        'to_branch_id',
        'to_cash_bank_account_id',
        'customer_id',
        'supplier_id',
        'counterparty',
        'reference',
        'notes',
        'prices_include_vat',
        'vat_rate_id',
        'withholding_rate_id',
        'tax_invoice_number',
        'tax_invoice_date',
        'vat_capitalized',
        ...self::MONEY,
    ];

    protected $attributes = [
        'status' => 'draft',
    ];

    protected function casts(): array
    {
        return [
            'type' => CashTransactionType::class,
            'date' => 'immutable_date',
            'tax_invoice_date' => 'immutable_date',
            'status' => SalesDocumentStatus::class,
            'posted_at' => 'datetime',
            'prices_include_vat' => 'boolean',
            'vat_capitalized' => 'boolean',
            ...array_fill_keys(self::MONEY, MoneyCast::class),
        ];
    }

    /**
     * @return HasMany<CashTransactionLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(CashTransactionLine::class, 'cash_transaction_id')->orderBy('line_no');
    }

    public function getForeignKey(): string
    {
        return 'cash_transaction_id';
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    /**
     * @return BelongsTo<CashBankAccount, $this>
     */
    public function cashBankAccount(): BelongsTo
    {
        return $this->belongsTo(CashBankAccount::class)->withTrashed();
    }

    /**
     * @return BelongsTo<CashBankAccount, $this>
     */
    public function toCashBankAccount(): BelongsTo
    {
        return $this->belongsTo(CashBankAccount::class, 'to_cash_bank_account_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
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
     * Dokumen sumber pengembalian uang muka.
     *
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return MorphMany<DocumentTax, $this>
     */
    public function taxes(): MorphMany
    {
        return $this->morphMany(DocumentTax::class, 'taxable');
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function partner(): Customer|Supplier|null
    {
        return $this->customer ?? $this->supplier;
    }

    /**
     * Nama lawan transaksi untuk tampilan: pelanggan/supplier atau teks bebas.
     */
    public function counterpartyName(): ?string
    {
        return $this->partner()?->name ?? $this->counterparty;
    }

    public function isDraft(): bool
    {
        return $this->status === SalesDocumentStatus::Draft;
    }

    public function isPosted(): bool
    {
        return $this->status === SalesDocumentStatus::Posted;
    }

    public function isRefund(): bool
    {
        return $this->source_type !== null;
    }

    public function displayNumber(): string
    {
        return $this->number ?? __('sales.draft_number', ['id' => $this->id]);
    }

    /**
     * Cabang yang dipakai dokumen: cabang header, plus cabang tujuan untuk transfer.
     *
     * @return list<int>
     */
    public function branchIds(): array
    {
        return array_values(array_unique(array_filter([$this->branch_id, $this->to_branch_id])));
    }

    /**
     * Dokumen di cabang yang boleh diakses user (transfer: cabang asal atau tujuan).
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function accessibleBy(Builder $query, User $user): void
    {
        $ids = app(BranchAccess::class)->branchIdsFor($user);

        if ($ids !== null) {
            $query->where(fn (Builder $inner) => $inner
                ->whereIn($query->qualifyColumn('branch_id'), $ids)
                ->orWhereIn($query->qualifyColumn('to_branch_id'), $ids));
        }
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function posted(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), SalesDocumentStatus::Posted->value);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Models;

use App\Domain\Accounting\Models\Account;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Baris faktur pembelian. `cost_amount` = nilai yang didebit ke persediaan/beban
 * (DPP + bagian biaya tambahan, + PPN bila perusahaan tidak PKP).
 *
 * @property int $id
 * @property int $purchase_invoice_id
 * @property int $line_no
 * @property int $product_id
 * @property int $unit_id
 * @property string $quantity
 * @property string $ratio
 * @property string $base_quantity
 * @property Money $unit_price
 * @property string|null $discount_percent
 * @property Money $discount
 * @property Money $amount
 * @property bool $is_vat_applicable
 * @property bool $is_withholding_applicable
 * @property Money $dpp
 * @property Money $vat_base
 * @property Money $vat
 * @property Money $withholding_base
 * @property Money $withholding
 * @property Money $additional_cost
 * @property Money $cost_amount
 * @property int|null $debit_account_id
 * @property string $returned_quantity
 * @property string|null $notes
 * @property-read Product $product
 * @property-read Unit $unit
 * @property-read PurchaseInvoice $invoice
 */
class PurchaseInvoiceLine extends Model
{
    use BelongsToCompany;

    public const MONEY = ['unit_price', 'discount', 'amount', 'dpp', 'vat_base', 'vat', 'withholding_base', 'withholding', 'additional_cost', 'cost_amount'];

    protected $fillable = [
        'purchase_invoice_id',
        'line_no',
        'product_id',
        'unit_id',
        'quantity',
        'ratio',
        'base_quantity',
        'discount_percent',
        'is_vat_applicable',
        'is_withholding_applicable',
        'debit_account_id',
        'returned_quantity',
        'notes',
        ...self::MONEY,
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'ratio' => 'decimal:4',
            'base_quantity' => 'decimal:4',
            'returned_quantity' => 'decimal:4',
            'discount_percent' => 'decimal:4',
            'is_vat_applicable' => 'boolean',
            'is_withholding_applicable' => 'boolean',
            ...array_fill_keys(self::MONEY, MoneyCast::class),
        ];
    }

    /**
     * @return BelongsTo<PurchaseInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function debitAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'debit_account_id');
    }
}

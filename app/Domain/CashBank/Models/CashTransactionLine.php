<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Models;

use App\Domain\Accounting\Models\Account;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Baris kas masuk/keluar: akun lawan kas dan nilainya.
 *
 * @property int $id
 * @property int $cash_transaction_id
 * @property int $line_no
 * @property int $account_id
 * @property string|null $description
 * @property Money $amount
 * @property bool $is_vat_applicable
 * @property bool $is_withholding_applicable
 * @property Money $dpp
 * @property Money $vat_base
 * @property Money $vat
 * @property Money $withholding_base
 * @property Money $withholding
 * @property Money $cost_amount
 * @property-read Account $account
 */
class CashTransactionLine extends Model
{
    use BelongsToCompany;

    public const MONEY = ['amount', 'dpp', 'vat_base', 'vat', 'withholding_base', 'withholding', 'cost_amount'];

    protected $fillable = [
        'cash_transaction_id',
        'line_no',
        'account_id',
        'description',
        'is_vat_applicable',
        'is_withholding_applicable',
        ...self::MONEY,
    ];

    protected function casts(): array
    {
        return [
            'is_vat_applicable' => 'boolean',
            'is_withholding_applicable' => 'boolean',
            ...array_fill_keys(self::MONEY, MoneyCast::class),
        ];
    }

    /**
     * @return BelongsTo<CashTransaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(CashTransaction::class, 'cash_transaction_id');
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withTrashed();
    }
}

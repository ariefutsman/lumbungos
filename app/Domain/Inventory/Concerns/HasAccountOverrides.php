<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Concerns;

use App\Domain\Accounting\Models\Account;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Akun override opsional untuk kategori dan produk (D-035).
 * Prioritas pemakaian di transaksi: produk → kategori → akun default perusahaan.
 *
 * @mixin Model
 */
trait HasAccountOverrides
{
    /** Kolom akun override. */
    public const ACCOUNT_OVERRIDES = [
        'sales_account_id',
        'inventory_account_id',
        'cogs_account_id',
        'expense_account_id',
    ];

    /**
     * @return BelongsTo<Account, $this>
     */
    public function salesAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'sales_account_id');
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function inventoryAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'inventory_account_id');
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function cogsAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'cogs_account_id');
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'expense_account_id');
    }
}

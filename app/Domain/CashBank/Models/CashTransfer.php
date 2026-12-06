<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Models;

use App\Domain\CashBank\Enums\CashTransactionType;
use Illuminate\Database\Eloquent\Builder;

/**
 * Transfer kas/bank (TRF): baris `cash_transactions` dengan `type = transfer`.
 */
class CashTransfer extends CashTransaction
{
    protected static function booted(): void
    {
        static::addGlobalScope('cash_type', fn (Builder $query) => $query->where($query->qualifyColumn('type'), CashTransactionType::Transfer->value));
        static::creating(fn (CashTransfer $transaction) => $transaction->type = CashTransactionType::Transfer);
    }
}

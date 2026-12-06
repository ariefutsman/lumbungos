<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Models;

use App\Domain\CashBank\Enums\CashTransactionType;
use Illuminate\Database\Eloquent\Builder;

/**
 * Kas masuk (CI): baris `cash_transactions` dengan `type = in`.
 */
class CashIn extends CashTransaction
{
    protected static function booted(): void
    {
        static::addGlobalScope('cash_type', fn (Builder $query) => $query->where($query->qualifyColumn('type'), CashTransactionType::In->value));
        static::creating(fn (CashIn $transaction) => $transaction->type = CashTransactionType::In);
    }
}

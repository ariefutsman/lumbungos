<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Models;

use App\Domain\CashBank\Enums\CashTransactionType;
use Illuminate\Database\Eloquent\Builder;

/**
 * Kas keluar (CO): baris `cash_transactions` dengan `type = out`.
 */
class CashOut extends CashTransaction
{
    protected static function booted(): void
    {
        static::addGlobalScope('cash_type', fn (Builder $query) => $query->where($query->qualifyColumn('type'), CashTransactionType::Out->value));
        static::creating(fn (CashOut $transaction) => $transaction->type = CashTransactionType::Out);
    }
}

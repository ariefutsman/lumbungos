<?php

declare(strict_types=1);

namespace App\Domain\Accounting\DTOs;

use App\Domain\Accounting\Models\Account;
use App\Support\Money\Money;

/**
 * Satu baris neraca saldo: saldo bersih (debit − kredit) ditampilkan di kolom debit bila positif, kredit bila negatif.
 */
final readonly class TrialBalanceRow
{
    public function __construct(
        public Account $account,
        public Money $balance,
    ) {}

    public function debit(): Money
    {
        return $this->balance->isPositive() ? $this->balance : Money::zero();
    }

    public function credit(): Money
    {
        return $this->balance->isNegative() ? $this->balance->abs() : Money::zero();
    }
}

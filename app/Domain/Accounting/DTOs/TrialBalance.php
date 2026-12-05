<?php

declare(strict_types=1);

namespace App\Domain\Accounting\DTOs;

use App\Support\Money\Money;

final readonly class TrialBalance
{
    /**
     * @param  list<TrialBalanceRow>  $rows
     */
    public function __construct(
        public array $rows,
        public Money $totalDebit,
        public Money $totalCredit,
    ) {}

    public function isBalanced(): bool
    {
        return $this->totalDebit->isEqualTo($this->totalCredit);
    }
}

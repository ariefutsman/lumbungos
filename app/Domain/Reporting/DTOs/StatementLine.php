<?php

declare(strict_types=1);

namespace App\Domain\Reporting\DTOs;

use App\Domain\Accounting\Models\Account;
use App\Support\Money\Money;

/**
 * Satu akun di laporan keuangan dengan nilai sesuai sisi laporannya (mis. pendapatan positif bila kredit).
 */
final readonly class StatementLine
{
    public function __construct(
        public Account $account,
        public Money $amount,
    ) {}
}

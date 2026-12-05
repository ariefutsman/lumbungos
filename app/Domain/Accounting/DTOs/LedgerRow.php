<?php

declare(strict_types=1);

namespace App\Domain\Accounting\DTOs;

use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Satu mutasi di buku besar; `balance` adalah saldo berjalan (debit − kredit) setelah baris ini.
 */
final readonly class LedgerRow
{
    public function __construct(
        public int $journalId,
        public CarbonImmutable $date,
        public string $number,
        public string $description,
        public ?string $memo,
        public Money $debit,
        public Money $credit,
        public Money $balance,
    ) {}
}

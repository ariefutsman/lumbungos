<?php

declare(strict_types=1);

namespace App\Domain\Accounting\DTOs;

use App\Domain\Accounting\Models\Account;
use App\Support\Money\Money;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Buku besar satu akun (PRD 12.1): saldo awal, mutasi (berhalaman), total mutasi, saldo akhir. Semua saldo debit − kredit.
 */
final readonly class LedgerResult
{
    /**
     * @param  LengthAwarePaginator<int, LedgerRow>  $rows
     */
    public function __construct(
        public Account $account,
        public Money $opening,
        public LengthAwarePaginator $rows,
        public Money $totalDebit,
        public Money $totalCredit,
        public Money $closing,
    ) {}
}

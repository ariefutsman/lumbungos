<?php

declare(strict_types=1);

namespace App\Domain\CashBank\DTOs;

use App\Domain\Accounting\Models\JournalLine;
use App\Domain\CashBank\Models\BankStatementLine;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Laporan rekonsiliasi bank per tanggal (D-096).
 *
 * Saldo bank − hanya-di-bank masuk + hanya-di-bank keluar + hanya-di-buku masuk − hanya-di-buku keluar − saldo buku = selisih.
 */
final readonly class ReconciliationReport
{
    /**
     * @param  Collection<int, BankStatementLine>  $bankOnly
     * @param  Collection<int, JournalLine>  $bookOnly
     */
    public function __construct(
        public CashBankAccount $cashBank,
        public CarbonImmutable $date,
        public ?Money $bankBalance,
        public bool $bankBalanceFromStatement,
        public Money $bookBalance,
        public Collection $bankOnly,
        public Collection $bookOnly,
        public Money $bankOnlyIn,
        public Money $bankOnlyOut,
        public Money $bookOnlyIn,
        public Money $bookOnlyOut,
        public ?CarbonImmutable $firstStatementDate,
    ) {}

    public function adjustedBankBalance(): ?Money
    {
        return $this->bankBalance?->minus($this->bankOnlyIn)->plus($this->bankOnlyOut)->plus($this->bookOnlyIn)->minus($this->bookOnlyOut);
    }

    public function difference(): ?Money
    {
        return $this->adjustedBankBalance()?->minus($this->bookBalance);
    }

    public function isBalanced(): bool
    {
        return $this->difference()?->isZero() ?? false;
    }
}

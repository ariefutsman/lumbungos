<?php

declare(strict_types=1);

namespace App\Domain\Reporting\DTOs;

use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Neraca (PRD 12.1). Aset positif bila debit; liabilitas & ekuitas positif bila kredit.
 * Laba tahun berjalan dihitung dari laba rugi sejak awal tahun buku; laba tahun lalu yang belum
 * ditutup tampil sebagai baris tersendiri (D-101). Saat difilter per cabang, selisih jurnal antar cabang
 * (D-047, tanpa akun rekening antar cabang) tampil di sisi liabilitas & ekuitas (D-101).
 */
final readonly class BalanceSheet
{
    /**
     * @param  list<StatementGroup>  $assets
     * @param  list<StatementGroup>  $liabilities
     */
    public function __construct(
        public CarbonImmutable $asOf,
        public CarbonImmutable $fiscalYearStart,
        public array $assets,
        public array $liabilities,
        public StatementGroup $equity,
        public Money $currentYearEarnings,
        public Money $priorUnclosedEarnings,
        public Money $interBranch,
    ) {}

    public function totalAssets(): Money
    {
        return Money::sum(array_map(fn (StatementGroup $group): Money => $group->total, $this->assets));
    }

    public function totalLiabilities(): Money
    {
        return Money::sum(array_map(fn (StatementGroup $group): Money => $group->total, $this->liabilities));
    }

    public function totalEquity(): Money
    {
        return $this->equity->total->plus($this->currentYearEarnings)->plus($this->priorUnclosedEarnings);
    }

    public function totalLiabilitiesAndEquity(): Money
    {
        return $this->totalLiabilities()->plus($this->totalEquity())->plus($this->interBranch);
    }

    public function isBalanced(): bool
    {
        return $this->totalAssets()->isEqualTo($this->totalLiabilitiesAndEquity());
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Reporting\DTOs;

use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Laba Rugi (PRD 12.1). Pendapatan bernilai positif bila kredit, HPP/beban positif bila debit.
 */
final readonly class IncomeStatement
{
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public StatementGroup $revenue,
        public StatementGroup $cogs,
        public StatementGroup $expenses,
        public StatementGroup $otherIncome,
        public StatementGroup $otherExpenses,
    ) {}

    public function grossProfit(): Money
    {
        return $this->revenue->total->minus($this->cogs->total);
    }

    public function operatingProfit(): Money
    {
        return $this->grossProfit()->minus($this->expenses->total);
    }

    public function netIncome(): Money
    {
        return $this->operatingProfit()->plus($this->otherIncome->total)->minus($this->otherExpenses->total);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Reporting\DTOs;

use App\Domain\Accounting\Enums\CashFlowCategory;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Arus Kas metode langsung (PRD 12.1, D-102): per kelompok arus kas akun lawan, positif = kas masuk.
 */
final readonly class CashFlowStatement
{
    /**
     * @param  array<string, StatementGroup>  $categories  CashFlowCategory value → rincian akun lawan
     */
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public Money $opening,
        public array $categories,
        public Money $interBranch,
        public Money $closing,
    ) {}

    public function category(CashFlowCategory $category): StatementGroup
    {
        return $this->categories[$category->value];
    }

    public function netChange(): Money
    {
        return Money::sum(array_map(fn (StatementGroup $group): Money => $group->total, array_values($this->categories)))->plus($this->interBranch);
    }

    public function reconciles(): bool
    {
        return $this->opening->plus($this->netChange())->isEqualTo($this->closing);
    }
}

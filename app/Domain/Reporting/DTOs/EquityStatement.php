<?php

declare(strict_types=1);

namespace App\Domain\Reporting\DTOs;

use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Perubahan Ekuitas (PRD 12.1): ekuitas awal + mutasi akun ekuitas + laba bersih = ekuitas akhir.
 * Ekuitas termasuk laba yang belum ditutup ke Laba Ditahan.
 */
final readonly class EquityStatement
{
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public Money $opening,
        public StatementGroup $movements,
        public Money $netIncome,
        public Money $closing,
    ) {}

    public function reconciles(): bool
    {
        return $this->opening->plus($this->movements->total)->plus($this->netIncome)->isEqualTo($this->closing);
    }
}

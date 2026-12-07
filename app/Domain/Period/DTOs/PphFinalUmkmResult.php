<?php

declare(strict_types=1);

namespace App\Domain\Period\DTOs;

use App\Domain\Period\Models\Period;
use App\Domain\Tax\Models\TaxRate;
use App\Support\Money\Money;

/**
 * Hasil hitung PPh Final UMKM satu bulan (PRD 9.3, D-099): omzet bruto & pajak, total dan per cabang.
 */
final readonly class PphFinalUmkmResult
{
    /**
     * @param  array<int, Money>  $baseByBranch
     * @param  array<int, Money>  $taxByBranch
     */
    public function __construct(
        public Period $period,
        public TaxRate $rate,
        public Money $base,
        public Money $tax,
        public array $baseByBranch,
        public array $taxByBranch,
    ) {}
}

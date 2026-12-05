<?php

declare(strict_types=1);

namespace App\Domain\Tax\DTOs;

use App\Domain\Tax\Enums\TaxRoundingMode;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;

/**
 * Aturan pembulatan nilai pajak (PRD 9.3): bawaan rupiah penuh (0 desimal), HALF_UP.
 */
final readonly class TaxRounding
{
    public const PRECISIONS = [0, 2];

    public function __construct(
        public TaxRoundingMode $mode = TaxRoundingMode::HalfUp,
        public int $precision = 0,
    ) {}

    public function apply(BigNumber $value): BigDecimal
    {
        return $value->toScale($this->precision, $this->mode->toBrick());
    }
}

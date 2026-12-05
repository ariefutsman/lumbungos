<?php

declare(strict_types=1);

namespace App\Domain\Inventory\DTOs;

use App\Support\Money\Money;
use App\Support\Quantity\Decimal;
use Brick\Math\BigDecimal;

/**
 * Posisi stok satu produk-gudang: qty (skala 4), nilai (Rupiah), biaya rata-rata (skala 6).
 */
final readonly class StockState
{
    public function __construct(
        public BigDecimal $qty,
        public Money $value,
        public BigDecimal $avgCost,
    ) {}

    public static function empty(): self
    {
        return new self(Decimal::qty(0), Money::zero(), Decimal::cost(0));
    }

    public static function of(mixed $qty, mixed $value, mixed $avgCost): self
    {
        return new self(
            Decimal::qty($qty instanceof BigDecimal ? $qty : (string) $qty),
            $value instanceof Money ? $value : Money::of((string) $value),
            Decimal::cost($avgCost instanceof BigDecimal ? $avgCost : (string) $avgCost),
        );
    }
}

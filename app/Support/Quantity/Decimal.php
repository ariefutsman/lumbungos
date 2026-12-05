<?php

declare(strict_types=1);

namespace App\Support\Quantity;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Bantuan angka desimal tanpa float untuk qty (skala 4) dan biaya per unit (skala 6).
 */
final class Decimal
{
    public const QTY_SCALE = 4;

    public const COST_SCALE = 6;

    public static function qty(BigNumber|int|string|null $value): BigDecimal
    {
        return self::of($value)->toScale(self::QTY_SCALE, RoundingMode::HalfUp);
    }

    public static function cost(BigNumber|int|string|null $value): BigDecimal
    {
        return self::of($value)->toScale(self::COST_SCALE, RoundingMode::HalfUp);
    }

    public static function of(mixed $value): BigDecimal
    {
        if ($value === null || $value === '') {
            return BigDecimal::zero();
        }

        if (is_float($value)) {
            throw new InvalidArgumentException('Angka tidak boleh float.');
        }

        if ($value instanceof BigNumber) {
            return $value->toBigDecimal();
        }

        return BigDecimal::of((string) $value);
    }

    /**
     * "12.5000" → "12,5" untuk tampilan qty.
     */
    public static function display(BigNumber|int|string|null $value, int $maxScale = self::QTY_SCALE): string
    {
        $number = self::of($value)->toScale($maxScale, RoundingMode::HalfUp)->stripTrailingZeros();
        $negative = $number->isNegative();
        $parts = explode('.', (string) $number->abs());
        $integer = number_format((int) $parts[0], 0, ',', '.');

        if (strlen($parts[0]) > 15) {
            $integer = $parts[0];
        }

        return ($negative ? '-' : '').$integer.(isset($parts[1]) ? ','.$parts[1] : '');
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Shared\Support;

use App\Domain\Shared\Exceptions\MasterDataException;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;

/**
 * Parsing angka dari form tanpa float (string desimal, maksimal skala tertentu, tidak negatif).
 */
final class NumberInput
{
    public static function decimal(mixed $value, int $scale): BigDecimal
    {
        if (is_float($value)) {
            throw MasterDataException::make('number_invalid');
        }

        try {
            $number = BigDecimal::of(trim((string) $value));
        } catch (MathException) {
            throw MasterDataException::make('number_invalid');
        }

        if ($number->isNegative() || $number->getScale() > $scale) {
            throw MasterDataException::make('number_invalid');
        }

        return $number->toScale($scale, RoundingMode::Unnecessary);
    }

    public static function money(mixed $value): ?Money
    {
        return blank($value) ? null : Money::of(self::decimal($value, Money::SCALE));
    }

    public static function days(mixed $value): int
    {
        if (blank($value)) {
            return 0;
        }

        if (! is_int($value) && ! (is_string($value) && ctype_digit(trim($value)))) {
            throw MasterDataException::make('number_invalid');
        }

        $days = (int) $value;

        if ($days > 3650) {
            throw MasterDataException::make('number_invalid');
        }

        return $days;
    }
}

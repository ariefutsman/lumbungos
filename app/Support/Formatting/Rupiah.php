<?php

declare(strict_types=1);

namespace App\Support\Formatting;

use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;

/**
 * Format Rupiah Indonesia: titik sebagai pemisah ribuan, koma sebagai desimal.
 */
final class Rupiah
{
    private const PREFIX = 'Rp ';

    /**
     * Satuan ringkas, dari besar ke kecil (DESIGN Bagian 6.2).
     *
     * @var array<string, int>
     */
    private const COMPACT_UNITS = [
        'T' => 12,
        'M' => 9,
        'jt' => 6,
        'rb' => 3,
    ];

    /**
     * Format lengkap dengan 2 desimal, mis. "Rp 1.234.567,00".
     */
    public static function format(Money|BigNumber|int|string $amount): string
    {
        $value = self::toDecimal($amount)->toScale(Money::SCALE, RoundingMode::HalfUp);

        return self::withSign($value, self::number($value->abs(), Money::SCALE));
    }

    /**
     * Format tampilan: desimal hanya muncul bila tidak nol, mis. "Rp 1.234.567" atau "Rp 1.234.567,50".
     */
    public static function display(Money|BigNumber|int|string $amount): string
    {
        $value = self::toDecimal($amount)->toScale(Money::SCALE, RoundingMode::HalfUp);
        $hasFraction = ! $value->isEqualTo($value->toScale(0, RoundingMode::Down));

        return self::withSign($value, self::number($value->abs(), $hasFraction ? Money::SCALE : 0));
    }

    /**
     * Format ringkas untuk kartu dasbor, mis. "Rp 248,7 jt", "Rp 1,2 M", "Rp 850 rb".
     */
    public static function compact(Money|BigNumber|int|string $amount): string
    {
        $value = self::toDecimal($amount);
        $absolute = $value->abs();

        $units = self::COMPACT_UNITS;
        $labels = array_keys($units);

        foreach ($labels as $index => $label) {
            $divisor = BigDecimal::one()->withPointMovedRight($units[$label]);

            if ($absolute->isLessThan($divisor)) {
                continue;
            }

            $scaled = $absolute->dividedBy($divisor, 1, RoundingMode::HalfUp);

            // 999,95 jt dibulatkan menjadi 1.000 jt: naikkan ke satuan berikutnya.
            if ($index > 0 && $scaled->isGreaterThanOrEqualTo(1000)) {
                $label = $labels[$index - 1];
                $scaled = $absolute->dividedBy(
                    BigDecimal::one()->withPointMovedRight($units[$label]),
                    1,
                    RoundingMode::HalfUp,
                );
            }

            $decimals = $scaled->isEqualTo($scaled->toScale(0, RoundingMode::Down)) ? 0 : 1;

            return self::withSign($value, self::number($scaled, $decimals).' '.$label);
        }

        $whole = $absolute->toScale(0, RoundingMode::HalfUp);

        return self::withSign($value, self::number($whole, 0));
    }

    /**
     * Angka tanpa awalan "Rp", mis. "1.234.567,00".
     */
    public static function number(BigNumber|int|string $amount, int $decimals = Money::SCALE): string
    {
        $value = BigDecimal::of($amount)->toScale($decimals, RoundingMode::HalfUp);
        $negative = $value->isNegative();
        $value = $value->abs();

        [$integer, $fraction] = array_pad(explode('.', (string) $value, 2), 2, '');
        $integer = strrev(implode('.', str_split(strrev($integer), 3)));

        $formatted = $decimals > 0 ? $integer.','.$fraction : $integer;

        return ($negative ? '-' : '').$formatted;
    }

    private static function withSign(BigDecimal $value, string $formatted): string
    {
        return ($value->isNegative() ? '-' : '').self::PREFIX.$formatted;
    }

    private static function toDecimal(Money|BigNumber|int|string $amount): BigDecimal
    {
        return $amount instanceof Money ? $amount->getAmount() : BigDecimal::of($amount);
    }
}

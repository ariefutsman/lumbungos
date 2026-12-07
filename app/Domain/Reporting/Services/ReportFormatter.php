<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Reporting\Enums\ColumnFormat;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use App\Support\Quantity\Decimal;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use DateTimeInterface;

/**
 * Mengubah sel laporan menjadi teks (tampilan & PDF) atau nilai mentah (Excel), tanpa float.
 */
final class ReportFormatter
{
    public static function display(mixed $value, ColumnFormat $format): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($format) {
            ColumnFormat::Money => Rupiah::display(self::decimal($value)),
            ColumnFormat::Quantity => Decimal::display(self::decimal($value)),
            ColumnFormat::Integer => Rupiah::number(self::decimal($value), 0),
            ColumnFormat::Percent => Rupiah::number(self::decimal($value), 1).'%',
            ColumnFormat::Date => $value instanceof DateTimeInterface ? $value->format('d/m/Y') : (string) $value,
            ColumnFormat::Text => (string) $value,
        };
    }

    /**
     * Nilai untuk sel Excel: angka sebagai string desimal (ditulis bertipe numerik), tanggal d/m/Y, sisanya teks.
     */
    public static function raw(mixed $value, ColumnFormat $format): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match (true) {
            $format->isNumeric() => (string) self::decimal($value)->toScale($format === ColumnFormat::Quantity ? 4 : 2, RoundingMode::HalfUp)->stripTrailingZeros(),
            $value instanceof DateTimeInterface => $value->format('d/m/Y'),
            default => (string) $value,
        };
    }

    public static function isNegative(mixed $value, ColumnFormat $format): bool
    {
        return $format->isNumeric() && $value !== null && $value !== '' && self::decimal($value)->isNegative();
    }

    private static function decimal(mixed $value): BigDecimal
    {
        return match (true) {
            $value instanceof Money => $value->getAmount(),
            $value instanceof BigNumber => $value->toBigDecimal(),
            default => BigDecimal::of((string) $value),
        };
    }
}

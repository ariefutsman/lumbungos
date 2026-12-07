<?php

declare(strict_types=1);

namespace App\Domain\Import\Services;

use App\Domain\Import\Exceptions\ImportException;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Mengurai nilai teks dari sel spreadsheet tanpa float (D-092).
 *
 * - Angka: tanpa pemisah ribuan dianjurkan. Bila ada titik dan koma, yang terakhir = desimal. Bila hanya satu jenis
 *   pemisah dan muncul sekali = desimal (`1500,5` / `1500.5`); muncul lebih dari sekali = ribuan (`1.500.000`).
 * - Tanggal: `d/m/Y`, `d-m-Y`, atau `Y-m-d` (sel tanggal Excel sudah diubah pembaca menjadi `Y-m-d`).
 * - Ya/tidak: ya, y, yes, 1, true, benar / tidak, t, no, 0, false, salah.
 */
final class ImportValue
{
    public static function decimal(string $value, string $column, bool $required = false): ?string
    {
        $value = str_replace([' ', "\u{00A0}", 'Rp', 'rp'], '', trim($value));

        if ($value === '') {
            if ($required) {
                throw ImportException::make('required', ['column' => $column], $column);
            }

            return null;
        }

        $dots = substr_count($value, '.');
        $commas = substr_count($value, ',');

        if ($dots > 0 && $commas > 0) {
            $decimal = strrpos($value, '.') > strrpos($value, ',') ? '.' : ',';
            $thousands = $decimal === '.' ? ',' : '.';
            $value = str_replace($thousands, '', $value);
            $value = str_replace($decimal, '.', $value);
        } elseif ($commas > 1 || $dots > 1) {
            $value = str_replace([',', '.'], '', $value);
        } else {
            $value = str_replace(',', '.', $value);
        }

        try {
            return (string) BigDecimal::of($value);
        } catch (MathException) {
            throw ImportException::make('number_invalid', ['column' => $column], $column);
        }
    }

    public static function money(string $value, string $column, bool $required = false): ?string
    {
        $decimal = self::decimal($value, $column, $required);

        if ($decimal === null) {
            return null;
        }

        if (BigDecimal::of($decimal)->stripTrailingZeros()->getScale() > 2) {
            throw ImportException::make('money_scale', ['column' => $column], $column);
        }

        if (BigDecimal::of($decimal)->isNegative()) {
            throw ImportException::make('negative', ['column' => $column], $column);
        }

        return (string) BigDecimal::of($decimal)->toScale(2);
    }

    public static function quantity(string $value, string $column): string
    {
        $decimal = BigDecimal::of((string) self::decimal($value, $column, true));

        if (! $decimal->isPositive()) {
            throw ImportException::make('quantity_invalid', ['column' => $column], $column);
        }

        if ($decimal->stripTrailingZeros()->getScale() > 4) {
            throw ImportException::make('quantity_scale', ['column' => $column], $column);
        }

        return (string) $decimal->toScale(4);
    }

    public static function date(string $value, string $column, bool $required = true): ?CarbonImmutable
    {
        $value = trim($value);

        if ($value === '') {
            if ($required) {
                throw ImportException::make('required', ['column' => $column], $column);
            }

            return null;
        }

        foreach (['!d/m/Y', '!d-m-Y', '!Y-m-d', '!j/n/Y'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat($format, $value);
            } catch (Throwable) {
                continue;
            }

            if ($date !== null && $date->format(ltrim($format, '!')) === $value) {
                return $date;
            }
        }

        throw ImportException::make('date_invalid', ['column' => $column], $column);
    }

    public static function bool(string $value, string $column, bool $default): bool
    {
        $value = mb_strtolower(trim($value));

        return match (true) {
            $value === '' => $default,
            in_array($value, ['ya', 'y', 'yes', '1', 'true', 'benar'], true) => true,
            in_array($value, ['tidak', 't', 'no', 'n', '0', 'false', 'salah'], true) => false,
            default => throw ImportException::make('bool_invalid', ['column' => $column], $column),
        };
    }

    public static function code(string $value): string
    {
        return mb_strtoupper(trim($value));
    }
}

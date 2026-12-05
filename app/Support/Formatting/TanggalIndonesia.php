<?php

declare(strict_types=1);

namespace App\Support\Formatting;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Format tanggal Indonesia (PRD 16, DESIGN 7):
 * - tabel: "08/12/2026" (d/m/Y)
 * - teks: "8 Des 2026"
 * - panjang: "8 Desember 2026"
 */
final class TanggalIndonesia
{
    /** @var array<int, string> */
    private const MONTHS = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    /** @var array<int, string> */
    private const MONTHS_SHORT = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    public const TABLE_FORMAT = 'd/m/Y';

    public static function table(DateTimeInterface|string $date): string
    {
        return self::toDate($date)->format(self::TABLE_FORMAT);
    }

    public static function short(DateTimeInterface|string $date): string
    {
        $date = self::toDate($date);

        return $date->day.' '.self::monthShort($date->month).' '.$date->year;
    }

    public static function long(DateTimeInterface|string $date): string
    {
        $date = self::toDate($date);

        return $date->day.' '.self::monthName($date->month).' '.$date->year;
    }

    /**
     * Nama periode, mis. "Desember 2026".
     */
    public static function period(DateTimeInterface|string $date): string
    {
        $date = self::toDate($date);

        return self::monthName($date->month).' '.$date->year;
    }

    public static function monthName(int $month): string
    {
        return self::MONTHS[$month] ?? throw new InvalidArgumentException("Bulan tidak valid: {$month}");
    }

    public static function monthShort(int $month): string
    {
        return self::MONTHS_SHORT[$month] ?? throw new InvalidArgumentException("Bulan tidak valid: {$month}");
    }

    private static function toDate(DateTimeInterface|string $date): CarbonImmutable
    {
        return $date instanceof DateTimeInterface
            ? CarbonImmutable::instance($date)
            : CarbonImmutable::parse($date);
    }
}

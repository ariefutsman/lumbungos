<?php

declare(strict_types=1);

namespace App\Support\Theme;

use Filament\Support\Colors\Color;
use InvalidArgumentException;

/**
 * Membuat palet 50–950 untuk Filament dengan warna merek tepat di shade tertentu.
 *
 * `Color::hex()` bawaan Filament menormalkan kecerahan, sehingga #0F3D3E berubah
 * menjadi teal terang. Di sini shade di bawah jangkar dicampur putih, dan shade di atas
 * jangkar dicampur hitam, sehingga warna asli dari docs/DESIGN-LumbungOS.md tetap terpakai.
 */
final class BrandPalette
{
    public const PRIMARY = '#0F3D3E';

    public const PRIMARY_HOVER = '#0A2A2B';

    public const ACCENT = '#E0A526';

    public const SUCCESS = '#1F7A4D';

    public const DANGER = '#A33A12';

    private const SHADES = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

    /** Proporsi putih menurut jarak (langkah) dari shade jangkar ke arah terang. */
    private const TINT = [1 => 0.18, 2 => 0.38, 3 => 0.58, 4 => 0.75, 5 => 0.88, 6 => 0.95, 7 => 0.97, 8 => 0.98, 9 => 0.99, 10 => 0.995];

    /** Proporsi hitam menurut jarak dari shade jangkar ke arah gelap. */
    private const SHADE = [1 => 0.16, 2 => 0.32, 3 => 0.46, 4 => 0.6, 5 => 0.7, 6 => 0.78, 7 => 0.84, 8 => 0.88, 9 => 0.92, 10 => 0.95];

    /**
     * @return array<int, string> shade => warna oklch()
     */
    public static function make(string $hex, int $anchor = 600): array
    {
        $anchorIndex = array_search($anchor, self::SHADES, true);

        if ($anchorIndex === false) {
            throw new InvalidArgumentException("Shade jangkar tidak valid: {$anchor}");
        }

        [$red, $green, $blue] = self::toRgb($hex);
        $palette = [];

        foreach (self::SHADES as $index => $shade) {
            $distance = $index - $anchorIndex;

            if ($distance === 0) {
                $mixed = [$red, $green, $blue];
            } elseif ($distance < 0) {
                $amount = self::TINT[-$distance];
                $mixed = array_map(fn (int $channel): float => $channel + ((255 - $channel) * $amount), [$red, $green, $blue]);
            } else {
                $amount = self::SHADE[$distance];
                $mixed = array_map(fn (int $channel): float => $channel * (1 - $amount), [$red, $green, $blue]);
            }

            $palette[$shade] = Color::convertToOklch(sprintf(
                '#%02X%02X%02X',
                (int) round($mixed[0]),
                (int) round($mixed[1]),
                (int) round($mixed[2]),
            ));
        }

        return $palette;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private static function toRgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        if (! preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
            throw new InvalidArgumentException("Warna hex tidak valid: #{$hex}");
        }

        return [
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        ];
    }
}

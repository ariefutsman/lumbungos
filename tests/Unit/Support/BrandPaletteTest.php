<?php

declare(strict_types=1);

use App\Support\Theme\BrandPalette;
use Filament\Support\Colors\Color;

it('menaruh warna merek tepat di shade jangkar', function (string $hex, int $anchor) {
    $palette = BrandPalette::make($hex, $anchor);

    expect(array_keys($palette))->toBe([50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950])
        ->and($palette[$anchor])->toBe(Color::convertToOklch($hex));
})->with([
    'primary' => [BrandPalette::PRIMARY, 600],
    'warning' => [BrandPalette::ACCENT, 400],
    'success' => [BrandPalette::SUCCESS, 600],
    'danger' => [BrandPalette::DANGER, 600],
]);

it('menyusun shade dari terang ke gelap', function () {
    $lightness = array_map(
        fn (string $color): float => (float) sscanf($color, 'oklch(%f')[0],
        BrandPalette::make(BrandPalette::PRIMARY),
    );

    $sorted = $lightness;
    rsort($sorted);

    expect(array_values($lightness))->toBe($sorted);
});

it('teks putih di atas tombol utama memenuhi kontras WCAG AA', function () {
    $bg = BrandPalette::make(BrandPalette::PRIMARY)[600];

    expect(Color::calculateContrastRatio($bg, '#FFFFFF'))->toBeGreaterThanOrEqual(4.5);
});

it('menolak warna hex yang tidak valid', function () {
    BrandPalette::make('#XYZ123');
})->throws(InvalidArgumentException::class);

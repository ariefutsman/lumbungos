<?php

declare(strict_types=1);

dataset('variants', [
    'dark-text' => ['dark-text', '#0F3D3E', '#A8690F'],
    'light-text' => ['light-text', '#F5F7F6', '#E0A526'],
    'mono' => ['mono', '#141414', '#141414'],
]);

dataset('sizes', [
    'sm' => ['sm', 34, 22],
    'md' => ['md', 48, 30],
    'lg' => ['lg', 96, 64],
]);

it('merender lockup untuk setiap varian dan ukuran', function (
    string $variant,
    string $wordColor,
    string $osColor,
    string $size,
    int $markSize,
    int $textSize,
) {
    $html = (string) $this->blade(
        '<x-brand-logo :variant="$variant" :size="$size" />',
        ['variant' => $variant, 'size' => $size],
    );

    expect($html)
        ->toContain('data-variant="'.$variant.'"')
        ->toContain('data-size="'.$size.'"')
        ->toContain('width="'.$markSize.'"')
        ->toContain('font-size: '.$textSize.'px')
        ->toContain('color: '.$wordColor.';')
        ->toContain('Lumbung<span style="color: '.$osColor.';">OS</span>')
        ->toContain("font-family: 'Space Grotesk'");
})->with('variants')->with('sizes');

it('memakai blok emas berongga pada varian mono', function () {
    $html = (string) $this->blade('<x-brand-logo variant="mono" />');

    expect($html)
        ->toContain('stroke="#141414"')
        ->not->toContain('#E0A526');
});

it('memakai varian dark-text ukuran md secara default', function () {
    $html = (string) $this->blade('<x-brand-logo />');

    expect($html)
        ->toContain('data-variant="dark-text"')
        ->toContain('data-size="md"');
});

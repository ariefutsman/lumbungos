<?php

declare(strict_types=1);

it('menyediakan semua file logo di public/images/brand', function (string $file) {
    expect(public_path("images/brand/{$file}"))->toBeFile();
})->with([
    'logo-mark.svg',
    'logo-mark-light.svg',
    'logo-mark-mono.svg',
    'app-icon.svg',
    'favicon.svg',
    'favicon.ico',
    'apple-touch-icon.png',
]);

it('memakai viewBox 120x120 pada semua SVG', function (string $file) {
    expect(file_get_contents(public_path("images/brand/{$file}")))->toContain('viewBox="0 0 120 120"');
})->with(['logo-mark.svg', 'logo-mark-light.svg', 'logo-mark-mono.svg', 'app-icon.svg', 'favicon.svg']);

it('memasang favicon di panel', function () {
    $this->get('/app/login')->assertSee('images/brand/favicon.svg', escape: false);
});

it('memakai bahasa Indonesia dan zona waktu Jakarta', function () {
    expect(app()->getLocale())->toBe('id')
        ->and(config('app.timezone'))->toBe('Asia/Jakarta')
        ->and(config('app.name'))->toBe('LumbungOS')
        ->and(__('app.navigation.dashboard'))->toBe('Dasbor')
        ->and(__('validation.required', ['attribute' => 'email']))->toBe('Kolom email wajib diisi.');
});

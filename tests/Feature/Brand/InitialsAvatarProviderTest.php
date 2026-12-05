<?php

declare(strict_types=1);

use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Models\User;

it('mengambil maksimal dua inisial', function (string $name, string $expected) {
    expect(InitialsAvatarProvider::initials($name))->toBe($expected);
})->with([
    ['Admin LumbungOS', 'AL'],
    ['siti', 'S'],
    ['Budi Santoso Wijaya', 'BS'],
    ['[SYSTEM] Admin', 'SA'],
    ['   ', '?'],
]);

it('membuat avatar SVG lokal berwarna emas dan hijau', function () {
    $user = User::factory()->make(['name' => 'Admin LumbungOS']);

    $url = (new InitialsAvatarProvider)->get($user);

    expect($url)->toStartWith('data:image/svg+xml;base64,');

    $svg = base64_decode(substr($url, strlen('data:image/svg+xml;base64,')));

    expect($svg)
        ->toContain('fill="#E0A526"')
        ->toContain('fill="#0F3D3E"')
        ->toContain('>AL</text>')
        ->not->toContain('ui-avatars.com');
});

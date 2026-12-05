<?php

declare(strict_types=1);

namespace App\Filament\AvatarProviders;

use App\Support\Theme\BrandPalette;
use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Avatar inisial lokal: lingkaran emas, teks hijau (DESIGN 6.1).
 *
 * Menggantikan UiAvatarsProvider bawaan Filament yang mengirim nama user ke layanan luar (ui-avatars.com).
 */
class InitialsAvatarProvider implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        $initials = self::initials(Filament::getNameForDefaultAvatar($record));

        $svg = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
            .'<circle cx="32" cy="32" r="32" fill="%s"/>'
            .'<text x="32" y="33" text-anchor="middle" dominant-baseline="central" '
            .'font-family="Inter, system-ui, sans-serif" font-size="26" font-weight="600" fill="%s">%s</text>'
            .'</svg>',
            BrandPalette::ACCENT,
            BrandPalette::PRIMARY,
            htmlspecialchars($initials, ENT_XML1 | ENT_QUOTES, 'UTF-8'),
        );

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    public static function initials(string $name): string
    {
        $initials = collect(preg_split('/\s+/u', trim($name)) ?: [])
            ->map(fn (string $segment): string => (string) preg_replace('/^[^\p{L}\p{N}]+/u', '', $segment))
            ->filter()
            ->take(2)
            ->map(fn (string $segment): string => mb_strtoupper(mb_substr($segment, 0, 1)))
            ->join('');

        return $initials !== '' ? $initials : '?';
    }
}

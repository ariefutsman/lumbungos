<?php

declare(strict_types=1);

namespace App\Filament;

use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Filament\Pages\Auth\Login;
use App\Support\Theme\BrandPalette;
use Filament\Panel;
use Filament\Support\Colors\Color;
use Illuminate\Contracts\View\View;

/**
 * Tampilan bersama panel `app` dan `platform` (DESIGN Bagian 2–4).
 */
final class PanelStyling
{
    public static function apply(Panel $panel): Panel
    {
        return $panel
            ->login(Login::class)
            ->brandName('LumbungOS')
            // Sidebar hijau memakai lockup terang; halaman tamu berlatar terang memakai lockup gelap.
            ->brandLogo(fn (): View => view('components.brand-logo', [
                'variant' => auth()->check() ? 'light-text' : 'dark-text',
                'size' => 'sm',
            ]))
            ->brandLogoHeight('2.25rem')
            ->favicon(asset('images/brand/favicon.svg'))
            // Palet dibuat dari warna DESIGN 2.1; Color::hex() bawaan menormalkan kecerahan sehingga warnanya bergeser.
            ->colors([
                'primary' => BrandPalette::make(BrandPalette::PRIMARY, anchor: 600),
                'warning' => BrandPalette::make(BrandPalette::ACCENT, anchor: 400),
                'success' => BrandPalette::make(BrandPalette::SUCCESS, anchor: 600),
                'danger' => BrandPalette::make(BrandPalette::DANGER, anchor: 600),
                'gray' => Color::Slate,
            ])
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->darkMode(false)
            ->topbar(false)
            ->sidebarCollapsibleOnDesktop()
            ->viteTheme('resources/css/filament/app/theme.css');
    }
}

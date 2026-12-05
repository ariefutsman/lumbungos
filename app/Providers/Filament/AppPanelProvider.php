<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Filament\Pages\Dashboard;
use App\Support\Theme\BrandPalette;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('app')
            ->path('app')
            ->login()
            ->brandName('LumbungOS')
            // Sidebar hijau memakai lockup terang; halaman tamu (masuk) berlatar terang memakai lockup gelap.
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
            ->viteTheme('resources/css/filament/app/theme.css')
            ->navigationGroups([
                NavigationGroup::make(fn (): string => __('app.navigation.sales')),
                NavigationGroup::make(fn (): string => __('app.navigation.purchasing')),
                NavigationGroup::make(fn (): string => __('app.navigation.cash_bank')),
                NavigationGroup::make(fn (): string => __('app.navigation.inventory')),
                NavigationGroup::make(fn (): string => __('app.navigation.accounting')),
                NavigationGroup::make(fn (): string => __('app.navigation.reports')),
                NavigationGroup::make(fn (): string => __('app.navigation.tax')),
                NavigationGroup::make(fn (): string => __('app.navigation.settings')),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

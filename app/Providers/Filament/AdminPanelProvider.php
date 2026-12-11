<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->passwordReset()
            ->brandName('LinCare Supermarket Admin')
            // Padding-trimmed copy of the client logo (same artwork, not recoloured).
            ->brandLogo(fn () => asset('images/logo-wide.png'))
            ->brandLogoHeight('2.6rem')
            ->favicon(asset(config('brand.logo')))
            ->font('DM Sans')
            ->darkMode(false)
            ->sidebarCollapsibleOnDesktop()
            // Navigate between admin pages without full reloads (only the content is swapped).
            ->spa()
            // Internal notification bell (notifications table): unread count, history, read/unread.
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->globalSearchKeyBindings(['ctrl+k', 'command+k'])
            ->colors([
                'primary' => Color::hex('#0500FE'),
                'danger' => Color::hex('#E80909'),
                'gray' => Color::Slate,
            ])
            ->navigationGroups([
                NavigationGroup::make('Orders & delivery'),
                NavigationGroup::make('Catalogue'),
                NavigationGroup::make('Inventory'),
                NavigationGroup::make('Storefront'),
                NavigationGroup::make('Administration'),
            ])
            // LinCare admin look (public/css/admin-theme.css) + sidebar/top-bar additions.
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => new HtmlString(
                '<link rel="stylesheet" href="'.asset('css/admin-theme.css').'?v='.@filemtime(public_path('css/admin-theme.css')).'">'
            ))
            // Leaflet map + live location script, only on the order page.
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('partials.gps-assets'), scopes: \App\Filament\Resources\Orders\Pages\ViewOrder::class)
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn () => view('filament.hooks.sidebar-footer'))
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => view('filament.hooks.topbar-user'))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                \App\Filament\Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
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

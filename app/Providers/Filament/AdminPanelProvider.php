<?php

namespace App\Providers\Filament;

use App\Filament\Support\InitialsAvatarProvider;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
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
            ->brandName('Raynuc Learning · Admin')
            ->brandLogo(fn () => view('filament.brand'))
            ->brandLogoHeight('2rem')
            ->favicon(asset('favicon.png'))
            ->colors([
                // Raynuc "Sage Study" brand colour, the same deep sage as the student site.
                // Raynuc sage, with #2d6b5b as the 600 shade that buttons use.
                'primary' => [
                    50 => 'oklch(0.975 0.012 173.8)',
                    100 => 'oklch(0.947 0.024 173.8)',
                    200 => 'oklch(0.9 0.042 173.8)',
                    300 => 'oklch(0.83 0.062 173.8)',
                    400 => 'oklch(0.68 0.08 173.8)',
                    500 => 'oklch(0.54 0.076 173.8)',
                    600 => 'oklch(0.482 0.069 173.8)',
                    700 => 'oklch(0.42 0.062 173.8)',
                    800 => 'oklch(0.36 0.053 173.8)',
                    900 => 'oklch(0.31 0.044 173.8)',
                    950 => 'oklch(0.22 0.032 173.8)',
                ],
                'gray' => Color::Stone,
                'info' => Color::Sky,
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'danger' => Color::Red,
            ])
            ->font('Figtree', url: asset('fonts/raynuc/figtree/index.css'), provider: LocalFontProvider::class)
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->maxContentWidth(Width::Full)
            ->sidebarCollapsibleOnDesktop()
            ->collapsibleNavigationGroups()
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            // Faster page changes (no full reloads) and a warning before leaving a form with unsaved edits.
            ->spa()
            ->unsavedChangesAlerts()
            ->navigationGroups(['Question bank', 'Exams', 'Library', 'Billing', 'Raynuc AI', 'Users & site'])
            ->databaseNotifications(false)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

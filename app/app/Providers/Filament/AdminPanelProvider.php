<?php

namespace App\Providers\Filament;

use App\Filament\Admin\Resources\DokumenPencairanDesaResource;
use App\Filament\Admin\Resources\RekomendasiPencairanDdResource;
use App\Http\Middleware\EnsureUserIsActive;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets;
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
        try {
            $appProfile = appProfile();
            $brandName = ($appProfile->region_level ?? 'Kecamatan').' '.($appProfile->region_name ?? 'SAE');
            $logoUrl = $appProfile->logo_path ? asset('storage/'.$appProfile->logo_path) : null;
        } catch (\Exception $e) {
            $brandName = 'Kecamatan SAE';
            $logoUrl = null;
        }

        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->profile()
            ->brandName($brandName)
            ->brandLogo($logoUrl)
            ->brandLogoHeight('2.5rem')
            ->colors([
                'primary' => Color::Slate,
                'gray' => Color::Slate,
                'info' => Color::Blue,
                'success' => Color::Teal,
                'warning' => Color::Amber,
                'danger' => Color::Rose,
            ])
            ->font('Outfit')
            ->sidebarCollapsibleOnDesktop()
            ->navigationItems([
                NavigationItem::make('Beranda Dashboard')
                    ->url(fn (): string => route('kecamatan.dashboard'))
                    ->icon('heroicon-o-home')
                    ->group('DASHBOARD UTAMA')
                    ->sort(-1),
            ])
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\\Filament\\Admin\\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\\Filament\\Admin\\Pages')
            ->pages([
                Pages\Dashboard::class,
            ])
            ->resources([
                DokumenPencairanDesaResource::class,
                RekomendasiPencairanDdResource::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Admin/Widgets'), for: 'App\\Filament\\Admin\\Widgets')
            ->widgets([
                Widgets\AccountWidget::class,
                Widgets\FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                EnsureUserIsActive::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

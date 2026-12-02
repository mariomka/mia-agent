<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Pages\McpConnections;
use App\Filament\Widgets\RecentCompletedSessionsWidget;
use App\Filament\Widgets\SpendingStatsWidget;
use App\Filament\Widgets\StatsOverviewWidget;
use Filament\Actions\Action;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

final class AdminPanelServiceProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName('Mia Agent')
            ->brandLogo(asset('images/mia-agent-logo.png'))
            ->darkModeBrandLogo(asset('images/mia-agent-logo-dark.png'))
            ->brandLogoHeight('30px')
            ->favicon(asset('images/mia-agent-logo-squared.png'))
            ->colors([
                'primary' => Color::Indigo,
            ])
            ->topNavigation()
            ->userMenuItems([
                Action::make('mcp_connections')
                    ->label('MCP Connections')
                    ->icon('heroicon-o-link')
                    ->url(fn (): string => McpConnections::getUrl()),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                StatsOverviewWidget::class,
                SpendingStatsWidget::class,
                RecentCompletedSessionsWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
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

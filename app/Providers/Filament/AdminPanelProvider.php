<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Modules\Platform\Http\Middleware\SetBranchContext;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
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
            ->passwordReset()
            ->emailVerification()
            ->profile()
            ->brandName('Institute Management')
            ->colors([
                'primary' => Color::Emerald,
            ])
            /*
             * TOTP is mandatory for staff (SECURITY.md §1, ADR-012). Filament
             * forces the setup screen on first login and challenges every
             * subsequent session. Recovery codes are single-use and hashed.
             *
             * The provider stays configured when enforcement is off, so an
             * account that already enrolled keeps being challenged; only the
             * forced setup is skipped (local development, `institute.require_mfa`).
             */
            ->multiFactorAuthentication(
                providers: [
                    AppAuthentication::make()
                        ->recoverable()
                        ->recoveryCodeCount(8)
                        ->codeWindow(8),
                ],
                isRequired: (bool) config('institute.require_mfa'),
            )
            ->navigationGroups([
                'Institute',
                'People',
                'Academics',
                'Finance',
                'Learning',
                'System',
            ])
            ->discoverResources(
                in: app_path('Modules/Platform/Filament/Resources'),
                for: 'App\\Modules\\Platform\\Filament\\Resources',
            )
            ->discoverResources(
                in: app_path('Modules/Admissions/Filament/Resources'),
                for: 'App\\Modules\\Admissions\\Filament\\Resources',
            )
            ->discoverResources(
                in: app_path('Modules/Academics/Filament/Resources'),
                for: 'App\\Modules\\Academics\\Filament\\Resources',
            )
            ->discoverResources(
                in: app_path('Modules/Students/Filament/Resources'),
                for: 'App\\Modules\\Students\\Filament\\Resources',
            )
            ->discoverResources(
                in: app_path('Modules/Finance/Filament/Resources'),
                for: 'App\\Modules\\Finance\\Filament\\Resources',
            )
            ->discoverPages(
                in: app_path('Modules/Platform/Filament/Pages'),
                for: 'App\\Modules\\Platform\\Filament\\Pages',
            )
            /*
             * Module pages have to be discovered per module. Only Platform pages
             * were registered, so a page shipped by another module (the Finance
             * report) existed, had a class and a view, and still answered 404.
             */
            ->discoverPages(
                in: app_path('Modules/Finance/Filament/Pages'),
                for: 'App\\Modules\\Finance\\Filament\\Pages',
            )
            ->pages([
                Dashboard::class,
            ])
            ->navigationItems([
                NavigationItem::make(fn (): string => __('learning.mapping.index_title'))
                    ->group('Learning')->icon('heroicon-o-academic-cap')
                    ->visible(fn (): bool => auth()->user()?->can('learning.mapping.manage') === true)
                    ->url(fn (): string => route('learning.mappings.index')),
                NavigationItem::make(fn (): string => __('ui.nav.integration_issues'))
                    ->group('Learning')->icon('heroicon-o-arrow-path')
                    ->visible(fn (): bool => auth()->user()?->can('learning.sync.retry') === true)
                    ->url(fn (): string => route('integration-issues.index')),
                NavigationItem::make(fn (): string => __('ui.nav.audit'))
                    ->group('System')->icon('heroicon-o-clipboard-document-list')
                    ->visible(fn (): bool => auth()->user()?->can('platform.audit.view') === true)
                    ->url(fn (): string => route('audit-logs.index')),
            ])
            ->discoverWidgets(
                in: app_path('Modules/Platform/Filament/Widgets'),
                for: 'App\\Modules\\Platform\\Filament\\Widgets',
            )
            ->widgets([
                AccountWidget::class,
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
                /*
                 * Order matters: the context is read from the authenticated user,
                 * so it must run after Authenticate. The panel does not use the
                 * `web` middleware group, so without this entry every panel
                 * request ran unscoped and a branch admin's tables listed other
                 * branches' records (ROADMAP Phase 2.1).
                 */
                Authenticate::class,
                SetBranchContext::class,
            ]);
    }
}

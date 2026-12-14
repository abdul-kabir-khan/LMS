<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Modules\Platform\Http\Controllers\InstituteReportController;
use App\Modules\Platform\Services\InstituteReport;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\Widgets\AccountWidget;
use Illuminate\Support\Facades\Route;

class AdminPanelProvider extends StaffPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $this->staffPanel($panel)
            ->default()
            ->id('admin')
            ->path('admin')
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
            ->authenticatedRoutes(function (Panel $panel): void {
                Route::middleware([
                    $panel->getEmailVerifiedMiddleware(),
                    ...($panel->isMultiFactorAuthenticationRequired() ? [$panel->getMultiFactorAuthenticationRequiredMiddleware()] : []),
                    'can:reporting.report.view',
                ])->group(function (): void {
                    Route::get('/reports', [InstituteReportController::class, 'index'])->name('reports');
                    Route::get('/reports/download/{format}', [InstituteReportController::class, 'download'])
                        ->whereIn('format', ['csv', 'xlsx'])->middleware(['signed', 'throttle:15,1'])->name('reports.download');
                });
            })
            ->navigationItems([
                NavigationItem::make(fn (): string => __('reports.title'))
                    ->group('Institute')->icon('heroicon-o-chart-bar')
                    ->visible(fn (): bool => auth()->check() && InstituteReport::available(auth()->user()) !== [])
                    ->url(fn (): string => route('filament.admin.reports')),
                NavigationItem::make(fn (): string => __('attendance.title'))
                    ->group('Academics')->icon('heroicon-o-calendar-days')
                    ->visible(fn (): bool => auth()->user()?->can('academics.attendance.mark') === true)
                    ->url(fn (): string => route('filament.teaching.home')),
                NavigationItem::make(fn (): string => __('assessment.title'))
                    ->group('Academics')->icon('heroicon-o-clipboard-document-check')
                    ->visible(fn (): bool => auth()->user()?->can('academics.result.enter') === true)
                    ->url(fn (): string => route('filament.teaching.results')),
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
            ]);
    }
}

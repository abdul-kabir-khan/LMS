<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Modules\Academics\Http\Controllers\AttendanceController;
use Filament\Panel;
use Illuminate\Support\Facades\Route;

final class TeachingPanelProvider extends StaffPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $this->staffPanel($panel)
            ->id('teaching')
            ->path('teaching')
            ->authenticatedRoutes(function (Panel $panel): void {
                Route::middleware([
                    $panel->getEmailVerifiedMiddleware(),
                    ...($panel->isMultiFactorAuthenticationRequired() ? [$panel->getMultiFactorAuthenticationRequiredMiddleware()] : []),
                    'can:academics.attendance.mark',
                ])->group(function (): void {
                    Route::get('/', [AttendanceController::class, 'index'])->name('home');
                    Route::get('/sessions/{session}', [AttendanceController::class, 'show'])->name('roster');
                    Route::post('/sessions/{session}', [AttendanceController::class, 'store'])
                        ->middleware('throttle:60,1')->name('save');
                });
            });
    }
}

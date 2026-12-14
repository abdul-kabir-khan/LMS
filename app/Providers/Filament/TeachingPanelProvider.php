<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Modules\Academics\Http\Controllers\AttendanceController;
use App\Modules\Academics\Http\Controllers\CertificateController;
use App\Modules\Academics\Http\Controllers\ExamController;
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
                    Route::get('/results', [ExamController::class, 'index'])->name('results');
                    Route::prefix('results/{batch}')->whereNumber('batch')->group(function (): void {
                        Route::get('/', [ExamController::class, 'show'])->name('book');
                        Route::post('/exams', [ExamController::class, 'create'])->name('create');
                        Route::post('/exams/{exam}', [ExamController::class, 'record'])->whereNumber('exam')->name('marks');
                        Route::post('/publish', [ExamController::class, 'publish'])->name('publish');
                        Route::post('/issue/{enrollment}', [CertificateController::class, 'issue'])->whereNumber('enrollment')->name('issue');
                        Route::post('/revoke/{certificate}', [CertificateController::class, 'revoke'])->whereNumber('certificate')->name('revoke');
                    });
                    Route::get('/sessions/{session}', [AttendanceController::class, 'show'])->name('roster');
                    Route::post('/sessions/{session}', [AttendanceController::class, 'store'])
                        ->middleware('throttle:60,1')->name('save');
                });
            });
    }
}

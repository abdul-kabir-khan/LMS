<?php

declare(strict_types=1);

use App\Modules\Platform\Http\Controllers\HealthController;
use App\Modules\Students\Http\Controllers\StudentDocumentDownloadController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('home'))->name('home');

// Deployment/readiness probe (docs/ARCHITECTURE.md §11).
Route::get('/health', HealthController::class)->name('health');

// Student documents are private: the signed, expiring URL *is* the authorisation
// (DATA_MODEL.md §7 — documents are retained with the student record).
Route::get('/documents/{document}/download', StudentDocumentDownloadController::class)
    ->middleware('signed')
    ->name('student-documents.download');

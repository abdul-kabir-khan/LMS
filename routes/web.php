<?php

declare(strict_types=1);

use App\Modules\Platform\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('home'))->name('home');

// Deployment/readiness probe (docs/ARCHITECTURE.md §11).
Route::get('/health', HealthController::class)->name('health');

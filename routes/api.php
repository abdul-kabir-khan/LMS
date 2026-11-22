<?php

declare(strict_types=1);

use App\Modules\Finance\Http\Controllers\PaymentGatewayWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API routes
|--------------------------------------------------------------------------
|
| Inbound provider callbacks authenticate with their own signature, not a
| session, so they live here rather than in the web routes
| (API_AND_INTEGRATION.md §4).
|
*/

Route::post('/webhooks/payment', PaymentGatewayWebhookController::class)
    ->name('webhooks.payment');

<?php

use App\Http\Controllers\Calling\WebhookController;
use App\Http\Controllers\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

// Managed accounts use the platform credentials; bring-your-own-account tenants add their slug so the
// signature is checked against their own key.
Route::post('webhooks/payments/{gateway}', PaymentWebhookController::class)->name('webhooks.payments');

Route::post('webhooks/{kind}/{provider}/{team?}', WebhookController::class)
    ->whereIn('kind', ['voice', 'telephony'])
    ->name('webhooks.receive');

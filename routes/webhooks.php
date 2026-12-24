<?php

use App\Http\Controllers\Calling\AfricasTalkingCallbackController;
use App\Http\Controllers\Calling\InboundCallController;
use App\Http\Controllers\Calling\WebhookController;
use App\Http\Controllers\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

// Managed accounts use the platform credentials; bring-your-own-account tenants add their slug so the
// signature is checked against their own key.
Route::post('webhooks/payments/{gateway}', PaymentWebhookController::class)->name('webhooks.payments');

// Africa's Talking asks this what to do with a call once the person answers.
Route::post('webhooks/africastalking/voice', AfricasTalkingCallbackController::class)->name('webhooks.africastalking');

// A voice service asks this, as a call arrives, which agent answers and what it should know about the caller.
Route::post('webhooks/voice/{provider}/inbound', InboundCallController::class)->name('webhooks.inbound');

Route::post('webhooks/{kind}/{provider}/{team?}', WebhookController::class)
    ->whereIn('kind', ['voice', 'telephony'])
    ->name('webhooks.receive');

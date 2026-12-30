<?php

use App\Http\Controllers\Mobile\AppointmentController;
use App\Http\Controllers\Mobile\AuthController;
use App\Http\Controllers\Mobile\CallController;
use App\Http\Controllers\Mobile\CampaignController;
use App\Http\Controllers\Mobile\ConfigController;
use App\Http\Controllers\Mobile\ContactController;
use App\Http\Controllers\Mobile\InsightController;
use App\Http\Controllers\Mobile\MeController;
use App\Http\Controllers\Mobile\WorkspaceController;
use App\Http\Middleware\Mobile\AuthenticatePhone;
use App\Http\Middleware\Mobile\CheckAppVersion;
use App\Http\Middleware\Mobile\OnlyOnce;
use App\Http\Middleware\Mobile\OpenWorkspace;
use Illuminate\Support\Facades\Route;

// The phone app's own API, served under /api/mobile/v1. Customers' API is routes/api.php.
Route::middleware('throttle:mobile-open')->withoutMiddleware('throttle:api')->group(function () {
    Route::get('app/config', ConfigController::class)->name('config');
    Route::get('recordings/{recording}', [CallController::class, 'play'])->whereNumber('recording')->name('recordings.play');
});

Route::prefix('auth')->controller(AuthController::class)->middleware([CheckAppVersion::class, 'throttle:mobile-open'])->withoutMiddleware('throttle:api')->group(function () {
    Route::post('sign-up', 'signUp')->middleware('throttle:60,60,mobile-sign-up');
    Route::post('sign-in', 'signIn');
    Route::post('verify', 'verify');
    Route::post('resend', 'resend');
    Route::post('refresh', 'refresh');
    Route::post('sign-out', 'signOut');
    Route::post('password/forgot', 'forgot')->middleware('throttle:30,1,mobile-forgot');
    Route::post('password/reset', 'reset');
    Route::post('google', 'google');
    Route::post('recovery', 'recovery');
});

Route::middleware([CheckAppVersion::class, AuthenticatePhone::class, OnlyOnce::class])->group(function () {
    Route::get('me', [MeController::class, 'show']);
    Route::patch('me', [MeController::class, 'update']);
    Route::delete('me', [MeController::class, 'destroy']);
    Route::put('me/devices/{device}', [MeController::class, 'putDevice'])->where('device', '[A-Za-z0-9-]{8,64}');
    Route::delete('me/devices/{device}', [MeController::class, 'deleteDevice'])->where('device', '[A-Za-z0-9-]{8,64}');
    Route::post('workspaces', [WorkspaceController::class, 'store'])->middleware('throttle:10,60,mobile-workspaces');
    Route::post('voice/token', [CallController::class, 'notYet']);

    Route::prefix('workspaces/{workspace}')->whereNumber(['workspace', 'call', 'campaign', 'contact', 'appointment'])->middleware(OpenWorkspace::class)->group(function () {
        Route::controller(WorkspaceController::class)->group(function () {
            Route::get('/', 'show');
            Route::patch('/', 'update');
            Route::get('members', 'members');
        });
        Route::controller(InsightController::class)->group(function () {
            Route::get('dashboard', 'dashboard');
            Route::get('analytics', 'analytics');
            Route::get('billing', 'billing');
            Route::post('assistant/messages', 'ask')->middleware('throttle:15,1,mobile-assistant');
            Route::get('notifications', 'notifications');
            Route::post('notifications/read', 'read');
        });
        Route::controller(CallController::class)->group(function () {
            Route::get('calls', 'index');
            Route::get('calls/{call}', 'show');
            Route::patch('calls/{call}', 'update');
            Route::get('calls/{call}/recording', 'recording');
            Route::post('calls/{call}/{action}', 'notYet')->whereIn('action', ['answer', 'decline', 'hang-up']);
        });
        Route::controller(CampaignController::class)->group(function () {
            Route::get('campaign-options', 'options');
            Route::get('campaigns', 'index');
            Route::post('campaigns', 'store');
            Route::post('campaigns/estimate', 'estimate');
            Route::get('campaigns/{campaign}', 'show');
            Route::patch('campaigns/{campaign}', 'update');
            Route::post('campaigns/{campaign}/launch', 'launch');
            Route::post('campaigns/{campaign}/pause', 'pause');
            Route::post('campaigns/{campaign}/resume', 'resume');
        });
        Route::controller(ContactController::class)->group(function () {
            Route::get('lists', 'lists');
            Route::get('contacts', 'index');
            Route::post('contacts', 'store');
            Route::get('contacts/phones', 'phones');
            Route::patch('contacts/{contact}', 'update');
            Route::delete('contacts/{contact}', 'destroy');
            Route::post('contacts/{contact}/block', 'block');
            Route::post('contacts/{contact}/allow', 'allow');
        });
        Route::controller(AppointmentController::class)->group(function () {
            Route::get('appointments', 'index');
            Route::post('appointments', 'store');
            Route::get('availability', 'availability');
            Route::patch('appointments/{appointment}', 'update');
            Route::post('appointments/{appointment}/approve', 'approve');
        });
    });
});

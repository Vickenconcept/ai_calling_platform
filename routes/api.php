<?php

use App\Http\Controllers\Api\AgentController;
use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CallController;
use App\Http\Controllers\Api\CampaignController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\ContactListController;
use App\Http\Controllers\Api\PhoneNumberController;
use App\Http\Controllers\Api\WorkspaceController;
use App\Http\Controllers\Calling\AgentController as WebAgentController;
use App\Http\Controllers\Calling\TestCallController;
use App\Http\Middleware\EnforceApiKeyScope;
use App\Http\Middleware\EnsureTeamMembership;
use App\Http\Middleware\SetTenantContext;
use Illuminate\Support\Facades\Route;

// Served under /api/v1. Sign in first, then send "Authorization: Bearer <token>".
Route::name('api.')->group(function () {
    Route::middleware('throttle:6,1')->group(function () {
        Route::post('auth/register', [AuthController::class, 'register'])->name('register');
        Route::post('auth/login', [AuthController::class, 'login'])->name('login');
        Route::post('auth/forgot-password', [AuthController::class, 'forgotPassword'])->name('forgot-password');
    });

    Route::middleware(['auth:api', EnforceApiKeyScope::class])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('logout');
        Route::post('auth/verification', [AuthController::class, 'resendVerification'])->middleware('throttle:6,1')->name('verification');
        Route::get('me', [AuthController::class, 'me'])->name('me');
        Route::get('options', [WorkspaceController::class, 'options'])->name('options');

        Route::prefix('workspaces/{current_team}')
            ->middleware(['verified', EnsureTeamMembership::class, SetTenantContext::class])
            ->group(function () {
                Route::get('dashboard', [WorkspaceController::class, 'dashboard'])->name('dashboard');
                Route::get('settings', [WorkspaceController::class, 'settings'])->name('settings.show');
                Route::put('settings', [WorkspaceController::class, 'updateSettings'])->name('settings.update');
                Route::get('billing', [WorkspaceController::class, 'billing'])->name('billing');

                Route::apiResource('agents', AgentController::class);
                Route::post('agents/{agent}/publish', [AgentController::class, 'publish'])->name('agents.publish');
                Route::post('agents/{agent}/test-call', [WebAgentController::class, 'testCall'])->middleware('throttle:10,1')->name('agents.test-call');
                Route::get('test-calls/{call}', [TestCallController::class, 'show'])->name('test-calls.show');
                Route::post('test-calls/{call}/end', [TestCallController::class, 'end'])->name('test-calls.end');

                Route::get('numbers', [PhoneNumberController::class, 'index'])->name('numbers.index');
                Route::post('numbers/search', [PhoneNumberController::class, 'search'])->middleware('throttle:20,1')->name('numbers.search');
                Route::post('numbers/purchase', [PhoneNumberController::class, 'purchase'])->middleware('throttle:10,1')->name('numbers.purchase');
                Route::post('numbers/request-own', [PhoneNumberController::class, 'requestOwn'])->middleware('throttle:5,1')->name('numbers.request-own');
                Route::post('numbers/verify', [PhoneNumberController::class, 'verify'])->middleware('throttle:10,1')->name('numbers.verify');
                Route::post('numbers/{number}/connect', [PhoneNumberController::class, 'connect'])->middleware('throttle:10,1')->name('numbers.connect');
                Route::put('numbers/{number}/answering', [PhoneNumberController::class, 'answering'])->middleware('throttle:20,1')->name('numbers.answering');
                Route::delete('numbers/{number}', [PhoneNumberController::class, 'destroy'])->name('numbers.destroy');

                Route::get('contacts', [ContactController::class, 'index'])->name('contacts.index');
                Route::post('contacts', [ContactController::class, 'store'])->name('contacts.store');
                Route::post('contacts/import', [ContactController::class, 'import'])->name('contacts.import');
                Route::get('contacts/{contact}', [ContactController::class, 'show'])->name('contacts.show');
                Route::put('contacts/{contact}', [ContactController::class, 'update'])->name('contacts.update');
                Route::delete('contacts/{contact}', [ContactController::class, 'destroy'])->name('contacts.destroy');
                Route::post('contacts/{contact}/do-not-call', [ContactController::class, 'doNotCall'])->name('contacts.dnc');
                Route::post('contacts/{contact}/consent', [ContactController::class, 'consent'])->name('contacts.consent');

                Route::get('lists', [ContactListController::class, 'index'])->name('lists.index');
                Route::post('lists', [ContactListController::class, 'store'])->name('lists.store');
                Route::post('lists/{list}/contacts', [ContactListController::class, 'addContacts'])->name('lists.contacts');

                Route::get('campaigns', [CampaignController::class, 'index'])->name('campaigns.index');
                Route::post('campaigns', [CampaignController::class, 'store'])->name('campaigns.store');
                Route::post('campaigns/{campaign}/start', [CampaignController::class, 'start'])->name('campaigns.start');
                Route::post('campaigns/{campaign}/pause', [CampaignController::class, 'pause'])->name('campaigns.pause');
                Route::post('campaigns/{campaign}/contacts', [CampaignController::class, 'addContacts'])->name('campaigns.contacts');

                Route::get('appointments', [AppointmentController::class, 'index'])->name('appointments.index');
                Route::get('appointments/{appointment}', [AppointmentController::class, 'show'])->name('appointments.show');
                Route::put('appointments/{appointment}', [AppointmentController::class, 'update'])->name('appointments.update');

                Route::get('calls/live', [CallController::class, 'live'])->name('calls.live');
                Route::get('calls', [CallController::class, 'index'])->name('calls.index');
                Route::get('calls/{call}', [CallController::class, 'show'])->name('calls.show');
            });
    });
});

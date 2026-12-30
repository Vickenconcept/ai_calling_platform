<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AnalysisController;
use App\Http\Controllers\Admin\CallMonitorController;
use App\Http\Controllers\Admin\FailureController;
use App\Http\Controllers\Admin\GuideController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\NumberController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\Teams\TeamInvitationController;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureTeamMembership;
use App\Http\Middleware\RequireSetup;
use App\Http\Middleware\SetTenantContext;
use Illuminate\Support\Facades\Route;

Route::get('/', [SiteController::class, 'home'])->name('home');
Route::get('privacy', [SiteController::class, 'privacy'])->name('privacy');
Route::get('terms', [SiteController::class, 'terms'])->name('terms');
Route::get('calling-rules', [SiteController::class, 'callingRules'])->name('calling-rules');
Route::get('delete-request', [SiteController::class, 'deleteRequest'])->name('delete-request');
Route::get('billing', [SiteController::class, 'billing'])->middleware('auth')->name('billing');
Route::get('sitemap.xml', [SiteController::class, 'sitemap'])->name('sitemap');
Route::get('robots.txt', [SiteController::class, 'robots'])->name('robots');

Route::prefix('{current_team}')
    ->middleware(['auth', 'verified', EnsureTeamMembership::class, SetTenantContext::class, RequireSetup::class])
    ->group(function () {
        Route::get('onboarding', [OnboardingController::class, 'show'])->name('onboarding.show');
        Route::post('onboarding', [OnboardingController::class, 'store'])->middleware('throttle:10,1')->name('onboarding.store');
        Route::get('dashboard', DashboardController::class)->name('dashboard');
        require __DIR__.'/calling.php';
    });

Route::middleware(['auth'])->group(function () {
    Route::post('invitations/{invitation}/accept', [TeamInvitationController::class, 'accept'])->name('invitations.accept');
    Route::delete('invitations/{invitation}', [TeamInvitationController::class, 'decline'])->name('invitations.decline');
});

Route::prefix('admin')->name('admin.')->middleware(['auth', 'verified', EnsurePlatformAdmin::class])->group(function () {
    Route::get('/', [AdminController::class, 'index'])->name('index');
    Route::put('settings', [AdminController::class, 'settings'])->name('settings');
    Route::get('plans', [PlanController::class, 'index'])->name('plans.index');
    Route::post('plans', [PlanController::class, 'store'])->name('plans.store');
    Route::put('plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
    Route::delete('plans/{plan}', [PlanController::class, 'destroy'])->name('plans.destroy');
    Route::post('workspaces/{team:id}/plan', [PlanController::class, 'assign'])->name('workspaces.plan');
    Route::put('services/voice', [ServiceController::class, 'voice'])->name('services.voice');
    Route::get('services/voices/search', [ServiceController::class, 'searchVoices'])->middleware('throttle:30,1')->name('services.voices.search');
    Route::post('services/voices', [ServiceController::class, 'addVoice'])->name('services.voices.add');
    Route::post('services/voices/import', [ServiceController::class, 'importVoices'])->name('services.voices.import');
    Route::delete('services/voices/{voice}', [ServiceController::class, 'removeVoice'])->where('voice', '[A-Za-z0-9_-]+')->name('services.voices.remove');
    Route::put('services/carrier', [ServiceController::class, 'carrier'])->name('services.carrier');
    Route::get('analysis', [AnalysisController::class, 'index'])->name('analysis');
    Route::get('calls', [CallMonitorController::class, 'index'])->name('calls');
    Route::put('calls/workspaces/{team:id}/pause', [CallMonitorController::class, 'pause'])->name('calls.pause');
    Route::post('calls/chat', [CallMonitorController::class, 'ask'])->middleware('throttle:15,1')->name('calls.chat');
    Route::delete('calls/chat', [CallMonitorController::class, 'clear'])->name('calls.chat.clear');
    Route::get('guide', GuideController::class)->name('guide');
    Route::get('errors', [FailureController::class, 'index'])->name('errors');
    Route::put('errors/{failure}', [FailureController::class, 'resolve'])->name('errors.resolve');
    Route::post('workspaces/{team:id}/credit', [AdminController::class, 'credit'])->name('credit');
    Route::post('workspaces/{team:id}/trial', [AdminController::class, 'trial'])->name('workspaces.trial');
    Route::put('workspaces/{team:id}/limits', [AdminController::class, 'limits'])->name('workspaces.limits');

    Route::get('numbers', [NumberController::class, 'index'])->name('numbers.index');
    Route::put('numbers/settings', [NumberController::class, 'settings'])->name('numbers.settings');
    Route::post('numbers/register', [NumberController::class, 'register'])->middleware('throttle:10,1')->name('numbers.register');
    Route::post('numbers/{number}/connect', [NumberController::class, 'connect'])->middleware('throttle:10,1')->name('numbers.connect');
    Route::delete('numbers/{number}', [NumberController::class, 'destroy'])->name('numbers.destroy');
    Route::put('numbers/{number}', [NumberController::class, 'share'])->name('numbers.share');
    Route::put('workspaces/{team:id}/own-numbers', [NumberController::class, 'ownNumbers'])->name('workspaces.own-numbers');

    Route::get('services', [ServiceController::class, 'index'])->name('services.index');
    Route::put('services/{team:id}/{kind}/{provider}', [ServiceController::class, 'update'])->name('services.update');

    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::post('users', [UserController::class, 'store'])->name('users.store');
    Route::get('users/{user}', [UserController::class, 'show'])->name('users.show');
    Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::put('users/{user}/suspension', [UserController::class, 'suspend'])->name('users.suspend');
    Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    Route::post('users/{user}/impersonate', [ImpersonationController::class, 'start'])->name('users.impersonate');
});

// Outside the admin group: while impersonating, the signed-in user is the customer.
Route::post('impersonation/stop', [ImpersonationController::class, 'stop'])->middleware('auth')->name('impersonation.stop');

require __DIR__.'/settings.php';

<?php

use App\Http\Controllers\Calling\AgentController;
use App\Http\Controllers\Calling\BillingController;
use App\Http\Controllers\Calling\CallController;
use App\Http\Controllers\Calling\CampaignController;
use App\Http\Controllers\Calling\ContactController;
use App\Http\Controllers\Calling\IntegrationController;
use App\Http\Controllers\Calling\PhoneNumberController;
use App\Http\Controllers\Calling\SettingsController;
use Illuminate\Support\Facades\Route;

// Included inside the {current_team} group (auth + membership + tenant context).
Route::prefix('calling')->name('calling.')->group(function () {
    Route::get('agents', [AgentController::class, 'index'])->name('agents.index');
    Route::post('agents', [AgentController::class, 'store'])->name('agents.store');
    Route::post('agents/{agent}/publish', [AgentController::class, 'publish'])->name('agents.publish');
    Route::post('agents/{agent}/test-call', [AgentController::class, 'testCall'])->middleware('throttle:10,1')->name('agents.test-call');
    Route::delete('agents/{agent}', [AgentController::class, 'destroy'])->name('agents.destroy');

    Route::get('numbers', [PhoneNumberController::class, 'index'])->name('numbers.index');
    Route::post('numbers', [PhoneNumberController::class, 'store'])->name('numbers.store');
    Route::post('numbers/search', [PhoneNumberController::class, 'search'])->name('numbers.search');
    Route::post('numbers/purchase', [PhoneNumberController::class, 'purchase'])->name('numbers.purchase');
    Route::delete('numbers/{number}', [PhoneNumberController::class, 'destroy'])->name('numbers.destroy');

    Route::get('contacts', [ContactController::class, 'index'])->name('contacts.index');
    Route::post('contacts/import', [ContactController::class, 'import'])->name('contacts.import');
    Route::post('contacts/{contact}/do-not-call', [ContactController::class, 'doNotCall'])->name('contacts.dnc');
    Route::post('contacts/{contact}/consent', [ContactController::class, 'consent'])->name('contacts.consent');

    Route::get('campaigns', [CampaignController::class, 'index'])->name('campaigns.index');
    Route::post('campaigns', [CampaignController::class, 'store'])->name('campaigns.store');
    Route::post('campaigns/{campaign}/start', [CampaignController::class, 'start'])->name('campaigns.start');
    Route::post('campaigns/{campaign}/pause', [CampaignController::class, 'pause'])->name('campaigns.pause');
    Route::post('campaigns/{campaign}/contacts', [CampaignController::class, 'addContacts'])->name('campaigns.contacts');

    Route::get('live', [CallController::class, 'live'])->name('live');
    Route::get('calls', [CallController::class, 'index'])->name('calls.index');
    Route::get('calls/{call}', [CallController::class, 'show'])->name('calls.show');

    Route::get('integrations', [IntegrationController::class, 'index'])->name('integrations.index');
    Route::put('integrations/{kind}/{provider}', [IntegrationController::class, 'update'])->name('integrations.update');
    Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');

    Route::get('billing', [BillingController::class, 'index'])->name('billing.index');
});

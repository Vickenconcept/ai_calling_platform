<?php

use App\Http\Controllers\Calling\AgentController;
use App\Http\Controllers\Calling\AlertController;
use App\Http\Controllers\Calling\ApiKeyController;
use App\Http\Controllers\Calling\AppointmentController;
use App\Http\Controllers\Calling\BillingController;
use App\Http\Controllers\Calling\CallController;
use App\Http\Controllers\Calling\CampaignController;
use App\Http\Controllers\Calling\ContactController;
use App\Http\Controllers\Calling\ContactListController;
use App\Http\Controllers\Calling\InsightChatController;
use App\Http\Controllers\Calling\InsightController;
use App\Http\Controllers\Calling\IntegrationController;
use App\Http\Controllers\Calling\PaymentController;
use App\Http\Controllers\Calling\PhoneNumberController;
use App\Http\Controllers\Calling\PlanController;
use App\Http\Controllers\Calling\SettingsController;
use App\Http\Controllers\Calling\TestCallController;
use App\Http\Controllers\Calling\VoiceSampleController;
use App\Http\Middleware\EnsureTeamMembership;
use Illuminate\Support\Facades\Route;

// Included inside the {current_team} group (auth + membership + tenant context).
Route::prefix('calling')->name('calling.')->group(function () {
    Route::get('agents', [AgentController::class, 'index'])->name('agents.index');
    Route::get('voices/{profile}/sample', VoiceSampleController::class)->middleware('throttle:60,1')->name('voices.sample');
    Route::post('agents', [AgentController::class, 'store'])->name('agents.store');
    Route::put('agents/{agent}', [AgentController::class, 'update'])->middleware('throttle:30,1')->name('agents.update');
    Route::post('agents/{agent}/publish', [AgentController::class, 'publish'])->name('agents.publish');
    Route::post('agents/{agent}/test-call', [AgentController::class, 'testCall'])->middleware('throttle:10,1')->name('agents.test-call');
    Route::get('test-allowance', [TestCallController::class, 'allowance'])->name('test-calls.allowance');
    Route::get('test-calls/{call}', [TestCallController::class, 'show'])->name('test-calls.show');
    Route::post('test-calls/{call}/end', [TestCallController::class, 'end'])->name('test-calls.end');
    Route::delete('agents/{agent}', [AgentController::class, 'destroy'])->name('agents.destroy');

    Route::get('numbers', [PhoneNumberController::class, 'index'])->name('numbers.index');
    Route::post('numbers/search', [PhoneNumberController::class, 'search'])->name('numbers.search');
    Route::post('numbers/purchase', [PhoneNumberController::class, 'purchase'])->name('numbers.purchase');
    Route::post('numbers/request-own', [PhoneNumberController::class, 'requestOwn'])->middleware('throttle:5,1')->name('numbers.request-own');
    Route::post('numbers/request-setup', [PhoneNumberController::class, 'requestSetup'])->middleware('throttle:5,1')->name('numbers.request-setup');
    Route::post('numbers/verify', [PhoneNumberController::class, 'verify'])->name('numbers.verify');
    Route::post('numbers/{number}/connect', [PhoneNumberController::class, 'connect'])->middleware('throttle:10,1')->name('numbers.connect');
    Route::put('numbers/{number}/answering', [PhoneNumberController::class, 'answering'])->middleware('throttle:20,1')->name('numbers.answering');
    Route::delete('numbers/{number}', [PhoneNumberController::class, 'destroy'])->name('numbers.destroy');

    Route::get('contacts', [ContactController::class, 'index'])->name('contacts.index');
    Route::post('contacts', [ContactController::class, 'store'])->name('contacts.store');
    Route::post('contacts/import', [ContactController::class, 'import'])->name('contacts.import');
    Route::delete('contacts/{contact}', [ContactController::class, 'destroy'])->name('contacts.destroy');
    Route::post('contacts/{contact}/do-not-call', [ContactController::class, 'doNotCall'])->name('contacts.dnc');
    Route::post('contacts/{contact}/allow', [ContactController::class, 'allow'])->name('contacts.allow');
    Route::post('contacts/{contact}/consent', [ContactController::class, 'consent'])->name('contacts.consent');

    Route::post('lists', [ContactListController::class, 'store'])->name('lists.store');
    Route::get('lists/{list}', [ContactListController::class, 'show'])->name('lists.show');
    Route::get('lists/{list}/candidates', [ContactListController::class, 'candidates'])->name('lists.candidates');
    Route::put('lists/{list}', [ContactListController::class, 'update'])->name('lists.update');
    Route::delete('lists/{list}', [ContactListController::class, 'destroy'])->name('lists.destroy');
    Route::post('lists/{list}/contacts', [ContactListController::class, 'addContacts'])->name('lists.contacts.add');
    Route::delete('lists/{list}/contacts', [ContactListController::class, 'removeContacts'])->name('lists.contacts.remove');

    Route::get('campaigns', [CampaignController::class, 'index'])->name('campaigns.index');
    Route::post('campaigns', [CampaignController::class, 'store'])->name('campaigns.store');
    Route::get('campaigns/lists', [CampaignController::class, 'lists'])->name('campaigns.lists');
    Route::get('campaigns/people', [CampaignController::class, 'people'])->name('campaigns.people');
    Route::get('campaigns/{campaign}/export', [CampaignController::class, 'export'])->middleware('throttle:20,1')->name('campaigns.export');
    Route::get('campaigns/{campaign}', [CampaignController::class, 'show'])->name('campaigns.show');
    Route::put('campaigns/{campaign}', [CampaignController::class, 'update'])->name('campaigns.update');
    Route::get('campaigns/{campaign}/estimate', [CampaignController::class, 'estimate'])->name('campaigns.estimate');
    Route::post('campaigns/audience', [CampaignController::class, 'audience'])->name('campaigns.audience');
    Route::post('campaigns/{campaign}/save-list', [CampaignController::class, 'saveAsList'])->name('campaigns.save-list');
    Route::post('campaigns/{campaign}/follow-up', [CampaignController::class, 'followUp'])->name('campaigns.follow-up');
    Route::post('campaigns/{campaign}/start', [CampaignController::class, 'start'])->name('campaigns.start');
    Route::post('campaigns/{campaign}/pause', [CampaignController::class, 'pause'])->name('campaigns.pause');
    Route::post('campaigns/{campaign}/contacts', [CampaignController::class, 'addContacts'])->name('campaigns.contacts');

    Route::get('live', [CallController::class, 'live'])->name('live');
    Route::get('calls', [CallController::class, 'index'])->name('calls.index');
    Route::get('calls/export', [CallController::class, 'export'])->middleware('throttle:20,1')->name('calls.export');
    Route::get('calls/{call}', [CallController::class, 'show'])->name('calls.show');

    Route::put('calls/{call}/handled', [CallController::class, 'handled'])->name('calls.handled');

    Route::get('alerts', [AlertController::class, 'index'])->name('alerts.index');
    Route::put('alerts/read', [AlertController::class, 'read'])->name('alerts.read');

    Route::get('appointments', [AppointmentController::class, 'index'])->name('appointments.index');
    Route::get('appointments/free', [AppointmentController::class, 'free'])->middleware('throttle:120,1')->name('appointments.free');
    Route::post('appointments', [AppointmentController::class, 'store'])->middleware('throttle:60,1')->name('appointments.store');
    Route::put('appointments/hours', [AppointmentController::class, 'booking'])->name('appointments.hours');
    Route::put('appointments/{appointment}', [AppointmentController::class, 'update'])->middleware('throttle:60,1')->name('appointments.update');

    Route::get('insights', [InsightController::class, 'index'])->name('insights.index');
    Route::put('insights/issues', [InsightController::class, 'mark'])->middleware('throttle:60,1')->name('insights.mark');
    Route::post('insights/advice', [InsightController::class, 'advise'])->middleware('throttle:10,1')->name('insights.advise');

    Route::post('insights/teach', [InsightController::class, 'teach'])->middleware('throttle:10,1')->name('insights.teach');
    Route::post('insights/chat', [InsightChatController::class, 'store'])->middleware('throttle:15,1')->name('insights.chat');
    Route::delete('insights/chat', [InsightChatController::class, 'destroy'])->name('insights.chat.clear');

    Route::get('integrations', [IntegrationController::class, 'index'])->name('integrations.index');
    Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');

    Route::get('developers', [ApiKeyController::class, 'index'])->name('developers.index');
    Route::post('developers/keys', [ApiKeyController::class, 'store'])->middleware('throttle:10,1')->name('developers.keys.store');
    Route::delete('developers/keys/{key}', [ApiKeyController::class, 'destroy'])->name('developers.keys.destroy');

    Route::get('billing', [BillingController::class, 'index'])->name('billing.index');
    Route::post('billing/pay', [PaymentController::class, 'store'])->middleware('throttle:10,1')->name('billing.pay');
    // Only the owner and admins of a workspace decide what it pays for every month.
    Route::middleware(EnsureTeamMembership::class.':admin')->group(function () {
        Route::post('billing/plan', [PlanController::class, 'store'])->middleware('throttle:10,1')->name('billing.plan.store');
        Route::delete('billing/plan', [PlanController::class, 'destroy'])->name('billing.plan.destroy');
    });
    Route::get('billing/return', [PaymentController::class, 'show'])->middleware('throttle:20,1')->name('billing.return');
});

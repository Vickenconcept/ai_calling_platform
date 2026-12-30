<?php

namespace App\Http\Controllers\Settings;

use App\Calling\Alerts\AppAlerts;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** What someone wants to hear about, on the website's bell and on their phone alike. */
class NotificationController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Notifications', ['switches' => AppAlerts::settingsOf($request->user())]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(array_map(fn () => ['sometimes', 'boolean'], AppAlerts::SWITCHES));
        $request->user()->forceFill(['notification_settings' => array_replace(AppAlerts::settingsOf($request->user()), array_map(boolval(...), $data))])->save();

        return back();
    }
}

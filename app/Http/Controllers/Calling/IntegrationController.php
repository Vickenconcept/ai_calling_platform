<?php

namespace App\Http\Controllers\Calling;

use App\Http\Controllers\Controller;
use App\Models\CallingSetting;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The workspace's own settings. Service setup lives in the admin area. */
class IntegrationController extends Controller
{
    public function index(Request $request): Response
    {
        $teamId = $request->attributes->get('team')->id;

        return Inertia::render('calling/Integrations', [
            'settings' => CallingSetting::forTeam($teamId)->refresh()->only(['kill_switch', 'recording_enabled', 'analysis_enabled', 'appointment_reminders_enabled', 'weekly_report_enabled', 'urgent_alerts_enabled', 'test_number', 'test_number_confirmed_at', 'mode']),
        ]);
    }
}

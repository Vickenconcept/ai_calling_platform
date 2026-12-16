<?php

namespace App\Http\Controllers\Api;

use App\Calling\Billing\Credits;
use App\Calling\Support\DashboardSummary;
use App\Calling\Support\WorkspaceSettings;
use App\Http\Controllers\Controller;
use App\Models\CallingSetting;
use App\Models\UsageEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkspaceController extends Controller
{
    public function dashboard(Request $request, DashboardSummary $summary, Credits $credits): JsonResponse
    {
        return response()->json($summary->forCurrentWorkspace() + ['balance_cents' => $credits->balanceCents($this->teamId($request))]);
    }

    public function settings(Request $request): JsonResponse
    {
        return $this->present(CallingSetting::forTeam($this->teamId($request)));
    }

    public function updateSettings(Request $request, WorkspaceSettings $settings): JsonResponse
    {
        return $this->present($settings->update($this->teamId($request), $request->validate(WorkspaceSettings::rules())));
    }

    /** Lists what the new-agent and new-campaign screens offer. */
    public function options(): JsonResponse
    {
        return response()->json([
            'agent_templates' => config('agent_templates'),
            'countries' => config('countries'),
            'campaign_defaults' => config('calling.defaults'),
        ]);
    }

    public function billing(Request $request, Credits $credits): JsonResponse
    {
        return response()->json([
            'balance_cents' => $credits->balanceCents($this->teamId($request)),
            'price_per_minute_cents' => (int) config('calling.billing.price_cents_per_minute'),
            'entries' => UsageEntry::query()->latest()->limit(30)->get(['id', 'type', 'quantity', 'amount_cents', 'description', 'created_at']),
        ]);
    }

    private function present(CallingSetting $settings): JsonResponse
    {
        return response()->json([
            'country' => $settings->country,
            'kill_switch' => (bool) $settings->kill_switch,
            'recording_enabled' => (bool) $settings->recording_enabled,
            'test_number' => $settings->test_number,
            'test_number_confirmed' => $settings->test_number_confirmed_at !== null,
        ]);
    }

    private function teamId(Request $request): int
    {
        return $request->attributes->get('team')->id;
    }
}

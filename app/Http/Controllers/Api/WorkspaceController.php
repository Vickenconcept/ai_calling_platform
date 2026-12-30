<?php

namespace App\Http\Controllers\Api;

use App\Calling\Billing\Credits;
use App\Calling\Billing\Plans;
use App\Calling\Support\DashboardSummary;
use App\Calling\Support\WorkspaceSettings;
use App\Http\Controllers\Controller;
use App\Models\CallingSetting;
use App\Models\UsageEntry;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

#[Group('Workspace', description: 'The workspace is the account a business works in: its settings, its credit and its figures. Every path below starts with `/workspaces/{slug}`.', weight: 20)]
class WorkspaceController extends Controller
{
    /**
     * Get the dashboard figures
     *
     * The numbers behind the home screen: calls in the last 7 days, how many were answered, how many went well, how many people asked to stop, calls live right now, how far setup has got, and the credit `balance_cents`.
     */
    public function dashboard(Request $request, DashboardSummary $summary, Credits $credits): JsonResponse
    {
        return response()->json($summary->forCurrentWorkspace() + ['balance_cents' => $credits->balanceCents($this->teamId($request))]);
    }

    /**
     * Get the workspace settings
     */
    public function settings(Request $request): JsonResponse
    {
        return $this->present(CallingSetting::forTeam($this->teamId($request)));
    }

    /**
     * Change the workspace settings
     *
     * Only the fields you send change. `kill_switch` pauses all calling for the workspace at once. A `test_number` is only used for test calls once `confirm_test_number` is true, to prove it is the person's own phone.
     */
    public function updateSettings(Request $request, WorkspaceSettings $settings): JsonResponse
    {
        return $this->present($settings->update($this->teamId($request), $request->validate(WorkspaceSettings::rules())));
    }

    /**
     * List the choices for forms
     *
     * The agent templates, the countries (with their dialling codes, time zones and languages) and the default campaign settings, so a new-agent or new-campaign screen can be built without hard-coding them. It does not depend on a workspace.
     */
    public function options(): JsonResponse
    {
        return response()->json([
            'agent_templates' => config('agent_templates'),
            'countries' => config('countries'),
            'campaign_defaults' => config('calling.defaults'),
        ]);
    }

    /**
     * Get the credit balance and recent usage
     *
     * All amounts are in cents. `entries` holds the last 30 charges and top-ups. `plan` is the name of the monthly plan, or null without one.
     */
    public function billing(Request $request, Credits $credits): JsonResponse
    {
        return response()->json([
            'balance_cents' => $credits->balanceCents($this->teamId($request)),
            'price_per_minute_cents' => app(Plans::class)->pricePerMinute($this->teamId($request)),
            'plan' => app(Plans::class)->current($this->teamId($request))?->plan->name,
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

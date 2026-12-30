<?php

namespace App\Http\Controllers\Mobile;

use App\Calling\Alerts\AppAlerts;
use App\Calling\Mobile\Format;
use App\Calling\Mobile\MobileError;
use App\Calling\Mobile\Spending;
use App\Enums\TeamRole;
use App\Http\Controllers\Controller;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\MobileDevice;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MeController extends Controller
{
    public function __construct(private readonly Spending $spending) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->profile($request->user()));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'country' => ['sometimes', 'required', 'string', Rule::in(array_keys((array) config('countries')))],
            'notificationSettings' => ['sometimes', 'array:'.implode(',', array_keys(AppAlerts::SWITCHES))],
            'notificationSettings.*' => ['boolean'],
        ]);
        $user = $request->user();
        if (isset($data['country'])) {
            $user->forceFill(['country' => $data['country']]);
        }
        if (isset($data['notificationSettings'])) {
            $user->forceFill(['notification_settings' => array_replace(AppAlerts::settingsOf($user), array_map(boolval(...), $data['notificationSettings']))]);
        }
        $user->save();

        return response()->json($this->profile($user));
    }

    /** Their own workspaces stop at once and are erased for good after a few days; ones they joined, they leave. */
    public function destroy(Request $request): JsonResponse
    {
        $request->validate(['confirm' => ['required', Rule::in(['DELETE'])]]);
        $user = $request->user();
        $owned = $user->ownedTeams()->get();
        if ($owned->contains(fn (Team $team) => $team->holdsPaidNumbers())) {
            throw MobileError::state('You still have a phone number that is paid for every month. Remove it on the website first.');
        }
        $erase = now()->addDays((int) config('calling.mobile.erase_after_days'));

        DB::transaction(function () use ($user, $owned, $erase) {
            foreach ($owned as $team) {
                $team->forceFill(['erase_after' => $erase])->save();
                User::query()->where('current_team_id', $team->id)->whereKeyNot($user->id)->eachById(
                    fn (User $member) => $member->forceFill(['current_team_id' => $member->fallbackTeam($team)?->id])->save(),
                );
                $team->delete();
            }
            $user->mobileSessions()->get()->each->delete();
            $user->delete();
        });

        // The clean-up runs once a day, so it may be the day after.
        return response()->json(['status' => 'deleting', 'completesBy' => $erase->copy()->addDay()->toDateString()], 202);
    }

    public function putDevice(Request $request, string $device): Response
    {
        $data = $request->validate([
            'platform' => ['required', Rule::in(['android', 'ios'])],
            'pushToken' => ['nullable', 'string', 'max:255'],
            'voipToken' => ['nullable', 'string', 'max:255'],
            'appVersion' => ['nullable', 'string', 'max:20'],
            'locale' => ['nullable', 'string', 'max:20'],
            'timeZone' => ['nullable', 'string', 'max:64'],
        ]);
        MobileDevice::query()->updateOrCreate(['device_id' => $device], [
            'user_id' => $request->user()->id, 'mobile_session_id' => $request->attributes->get('api_token')->mobile_session_id,
            'platform' => $data['platform'], 'push_token' => $data['pushToken'] ?? null, 'voip_token' => $data['voipToken'] ?? null,
            'app_version' => $data['appVersion'] ?? null, 'locale' => $data['locale'] ?? null, 'time_zone' => $data['timeZone'] ?? null,
        ]);

        return response()->noContent();
    }

    public function deleteDevice(Request $request, string $device): Response
    {
        $request->user()->mobileDevices()->where('device_id', $device)->delete();

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function profile(User $user): array
    {
        $teams = $user->teams()->orderBy('teams.id')->get();
        $waiting = Call::withoutGlobalScopes()->waitingForPerson()->whereIn('team_id', $teams->modelKeys())
            ->selectRaw('team_id, count(*) as n')->groupBy('team_id')->pluck('n', 'team_id');

        return [
            'id' => (string) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'country' => $user->country ?? ($user->current_team_id ? CallingSetting::forTeam($user->current_team_id)->refresh()->country : null),
            'notificationSettings' => AppAlerts::settingsOf($user),
            'workspaces' => $teams->map(fn (Team $team) => [
                'id' => (string) $team->id,
                'name' => $team->name,
                'role' => WorkspaceController::role(TeamRole::tryFrom((string) $team->pivot->role)),
                'waitingCount' => (int) ($waiting[$team->id] ?? 0),
                'credit' => Format::money($this->spending->balance($team->id)),
            ])->all(),
        ];
    }
}

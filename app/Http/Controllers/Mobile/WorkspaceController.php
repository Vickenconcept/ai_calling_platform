<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\Teams\CreateTeam;
use App\Calling\Appointments\BookingCalendar;
use App\Calling\Mobile\Format;
use App\Calling\Mobile\MobileError;
use App\Calling\Mobile\NewAccounts;
use App\Enums\TeamRole;
use App\Http\Controllers\Controller;
use App\Models\CallingSetting;
use App\Models\Contact;
use App\Models\PhoneNumber;
use App\Models\Team;
use App\Models\User;
use App\Rules\TeamName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WorkspaceController extends Controller
{
    public const ROUTINGS = ['ai', 'team-first', 'team-only'];

    public function __construct(private readonly BookingCalendar $calendar) {}

    public static function role(?TeamRole $role): string
    {
        return $role === TeamRole::Member || ! $role ? 'Staff' : $role->label();
    }

    public function store(Request $request, CreateTeam $create, NewAccounts $accounts): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191', new TeamName],
            'country' => ['required', 'string', Rule::in(array_keys((array) config('countries')))],
        ]);
        $team = DB::transaction(function () use ($request, $create, $accounts, $data) {
            $team = $create->handle($request->user(), $data['name']);
            $accounts->ready($team, $data['country']);

            return $team;
        });

        return response()->json($this->workspace($team, $request->user()), 201);
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->workspace($request->attributes->get('team'), $request->user()));
    }

    public function update(Request $request): JsonResponse
    {
        $team = $request->attributes->get('team');
        abort_unless($request->user()->teamRole($team)?->isAtLeast(TeamRole::Admin), 403);
        // A phone cannot be rung from here yet, and saying it will be would lose people's calls.
        if ($request->validate(['routing' => ['required', Rule::in(self::ROUTINGS)]])['routing'] !== 'ai') {
            throw MobileError::unavailable('Ringing your phone first isn\'t ready yet. The AI keeps answering for now.');
        }

        return response()->json($this->workspace($team, $request->user()));
    }

    public function members(Request $request): JsonResponse
    {
        return response()->json(['items' => $request->attributes->get('team')->members()->orderBy('users.id')->get()->map(fn (User $member) => [
            'id' => (string) $member->id, 'name' => $member->name, 'email' => $member->email,
            'role' => self::role($member->pivot->role instanceof TeamRole ? $member->pivot->role : TeamRole::tryFrom((string) $member->pivot->role)),
            'isYou' => $member->is($request->user()),
        ])->all()]);
    }

    /** @return array<string, mixed> */
    private function workspace(Team $team, User $user): array
    {
        $settings = CallingSetting::forTeam($team->id)->refresh();
        $booking = $this->calendar->settings($team->id);

        return [
            'id' => (string) $team->id,
            'name' => $team->name,
            'role' => self::role($user->teamRole($team)),
            // Only a number of their own: the lines everyone shares are not theirs to give out.
            'phone' => PhoneNumber::withoutGlobalScopes()->where('team_id', $team->id)->where('shared', false)->where('status', 'active')->orderBy('id')->value('e164'),
            'country' => $settings->country,
            'currency' => Format::CURRENCY,
            'timeZone' => $settings->localTimezone(),
            'routing' => 'ai',
            'ringSeconds' => 20,
            'contactCount' => Contact::withoutGlobalScopes()->where('team_id', $team->id)->count(),
            'memberCount' => $team->memberships()->count(),
            'lowCreditThreshold' => Format::money((int) config('calling.mobile.low_credit_cents')),
            'services' => array_map(fn (string $name, int $i) => ['id' => (string) ($i + 1), 'name' => $name], $booking['services'], array_keys($booking['services'])),
            'appointmentLengths' => $booking['lengths'],
            'openingHours' => array_map(fn (string $day) => ['day' => $day, 'opens' => $booking['opens'], 'bookableFrom' => $booking['opens'], 'closes' => $booking['closes']], $booking['days']),
            'breaks' => $booking['lunch'] ? [['title' => 'Break'] + $booking['lunch']] : [],
        ];
    }
}

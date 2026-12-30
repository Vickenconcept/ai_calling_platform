<?php

namespace Tests\Concerns;

use App\Calling\Mobile\Sessions;
use App\Models\Appointment;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Str;

trait UsesThePhoneApp
{
    use CreatesTenants {
        tenant as private anyTenant;
    }

    /** @return array{0: User, 1: Team} someone with a business in Nigeria */
    protected function tenant(): array
    {
        [$user, $team] = $this->anyTenant();
        CallingSetting::forTeam($team->id)->update(['country' => 'NG']);

        return [$user, $team];
    }

    /** Signs someone in on a phone and returns their tokens. @return array<string, mixed> */
    protected function signInOnPhone(User $user, bool $remember = true): array
    {
        $tokens = app(Sessions::class)->start($user, 'Pixel 8', $remember);
        $this->withToken($tokens['accessToken']);

        return $tokens;
    }

    protected function at(Team $team, string $path = ''): string
    {
        return rtrim("/api/mobile/v1/workspaces/{$team->id}/{$path}", '/');
    }

    /** @param  array<string, mixed>  $attrs */
    protected function pastCall(Team $team, array $attrs = []): Call
    {
        return Call::withoutGlobalScopes()->create($attrs + [
            'team_id' => $team->id, 'idempotency_key' => (string) Str::uuid(), 'direction' => 'inbound', 'status' => 'completed', 'outcome' => 'interested',
            'from_number' => '+2348011112222', 'to_number' => '+2348035550192', 'duration_seconds' => 90,
            'started_at' => now()->subMinutes(2), 'ended_at' => now(),
        ])->refresh();
    }

    /** @param  array<string, mixed>  $attrs */
    protected function appointment(Team $team, array $attrs = []): Appointment
    {
        return Appointment::factory()->create($attrs + ['team_id' => $team->id, 'has_time' => true, 'status' => 'booked']);
    }
}

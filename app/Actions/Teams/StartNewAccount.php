<?php

namespace App\Actions\Teams;

use App\Calling\Billing\Trial;
use App\Models\Team;
use App\Models\User;

/** A brand new account gets its own workspace, the setup wizard and the free trial. */
class StartNewAccount
{
    public function __construct(private readonly CreateTeam $createTeam, private readonly Trial $trial) {}

    public function handle(User $user, ?string $workspace = null): Team
    {
        $team = $this->createTeam->handle($user, $workspace ?? $user->name."'s Team", isPersonal: true);
        $team->forceFill(['needs_setup' => true])->save();
        $this->trial->start($team, $user->email);

        return $team;
    }
}

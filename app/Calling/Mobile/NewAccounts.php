<?php

namespace App\Calling\Mobile;

use App\Actions\Teams\StartNewAccount;
use App\Calling\Agents\AgentLibrary;
use App\Calling\Voice\VoiceProfileCatalog;
use App\Jobs\PublishAgentJob;
use App\Models\Agent;
use App\Models\CallingSetting;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Opens an account from the phone, ready to use: the app cannot make agents, so each workspace starts with one. */
class NewAccounts
{
    private const AGENT = 'Grace';

    public function __construct(private readonly StartNewAccount $start, private readonly AgentLibrary $library, private readonly VoiceProfileCatalog $voices) {}

    /** @param  array<string, mixed>  $signUp  checked by the controller; the password is already hashed */
    public function open(array $signUp): User
    {
        try {
            return DB::transaction(function () use ($signUp) {
                $user = new User(['name' => $signUp['name'], 'email' => $signUp['email'], 'password' => $signUp['password']]);
                $user->forceFill([
                    'phone' => $signUp['phone'], 'country' => $signUp['country'], 'email_verified_at' => now(),
                    'terms_version' => $signUp['terms_version'], 'terms_accepted_at' => $signUp['terms_accepted_at'],
                ])->save();
                $this->ready($this->start->handle($user, $signUp['business']), $signUp['country']);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw new MobileError(409, 'email_taken', 'That email already has an account. Sign in instead.');
        }
    }

    public function ready(Team $team, string $country): void
    {
        CallingSetting::forTeam($team->id)->update(['country' => $country]);
        // The web's setup wizard would only ask for the same things again.
        $team->forceFill(['needs_setup' => false, 'setup_profile' => ['industry' => 'general', 'business_name' => $team->name, 'country' => $country]])->save();
        $template = $this->library->templates('general')['appointment_setter'];
        $voice = collect($this->voices->all())->first(fn ($voice) => $voice->region === $country && $voice->gender === 'female');

        $agent = Agent::withoutGlobalScopes()->create([
            'team_id' => $team->id, 'name' => self::AGENT, 'business_name' => $team->name, 'use_case' => $template['use_case'],
            'objective' => $template['objective'], 'opening_line' => $template['opening_line'], 'qualification_questions' => $template['questions'],
            'knowledge' => $template['facts'], 'restrictions' => $template['restrictions'], 'voice_profile_id' => $voice?->id,
        ]);
        PublishAgentJob::dispatch($agent->id)->afterCommit();
    }
}

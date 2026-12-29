<?php

namespace App\Calling\Numbers;

use App\Calling\Billing\Credits;
use App\Calling\Calls\AgentPublisher;
use App\Calling\Data\AgentRef;
use App\Calling\Registry\ProviderRegistry;
use App\Models\Agent;
use App\Models\PhoneNumber;
use App\Models\Team;
use Throwable;

/**
 * Incoming calls cost money too. A workspace without credit, suspended or deleted stops being answered on its own
 * numbers, and is answered again by the same agent once that is put right.
 */
class AnsweringGuard
{
    public function __construct(
        private readonly Credits $credits,
        private readonly ProviderRegistry $registry,
        private readonly AgentPublisher $agents,
    ) {}

    /** One number failing does not stop the others; it is tried again on the next round. */
    public function sync(): void
    {
        $numbers = PhoneNumber::withoutGlobalScopes()->where('shared', false)->where('status', 'active')
            ->whereNotNull('voice_provider')->whereNotNull('inbound_agent_id');

        $may = [];
        foreach ($numbers->lazyById(100) as $number) {
            try {
                $may[$number->team_id] ??= $this->mayAnswer($number->team_id);
                if ($may[$number->team_id] === $number->answering_paused) {
                    $this->switch($number, $may[$number->team_id]);
                }
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    public function mayAnswer(int $teamId): bool
    {
        return Team::query()->mayCall()->whereKey($teamId)->exists() && $this->credits->hasCredit($teamId);
    }

    private function switch(PhoneNumber $number, bool $on): void
    {
        $agent = $on ? Agent::withoutGlobalScopes()->find($number->inbound_agent_id) : null;
        $agentId = $agent ? $this->agents->agentIdOn($agent, $number->voice_provider) : null;

        $this->registry->voiceAgentFor($number->team_id, $number->voice_provider)
            ->setInboundAgent($number->e164, $agentId ? new AgentRef($agentId) : null);
        $number->update(['answering_paused' => ! $on]);
    }
}

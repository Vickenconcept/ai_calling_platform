<?php

namespace App\Calling\Calls;

use App\Calling\Exceptions\AgentInUseException;
use App\Calling\Exceptions\NumberSetupException;
use App\Calling\Numbers\NumberProvisioner;
use App\Models\Agent;
use App\Models\Campaign;
use App\Models\PhoneNumber;

class AgentRemover
{
    public function __construct(private readonly NumberProvisioner $numbers) {}

    /** Stops the agent answering first, otherwise the voice provider keeps answering with a deleted agent. */
    public function remove(Agent $agent): void
    {
        // Deleting it would take the campaign with it, in the middle of calling.
        if (Campaign::query()->where('agent_id', $agent->id)->where('status', 'running')->exists()) {
            throw new AgentInUseException('A running campaign uses this agent. Pause the campaign first.');
        }

        foreach (PhoneNumber::query()->where('inbound_agent_id', $agent->id)->get() as $number) {
            try {
                $this->numbers->setAnswering($number, null);
            } catch (NumberSetupException) {
                // Not connected, so nothing is answering.
            }
        }
        $agent->delete();
    }
}

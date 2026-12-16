<?php

namespace App\Calling\Calls;

use App\Calling\Exceptions\NumberSetupException;
use App\Calling\Numbers\NumberProvisioner;
use App\Models\Agent;
use App\Models\PhoneNumber;

class AgentRemover
{
    public function __construct(private readonly NumberProvisioner $numbers) {}

    /** Stops the agent answering first, otherwise the voice provider keeps answering with a deleted agent. */
    public function remove(Agent $agent): void
    {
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

<?php

namespace App\Calling\Inbound;

use App\Calling\Calls\ConversationMemory;
use App\Models\Agent;
use App\Models\Call;
use App\Models\Contact;

/** Who an incoming call is for, and what the agent should know about the caller. */
final readonly class InboundRoute
{
    public const OWN_NUMBER = 'own_number';

    public const RECENT_CALL = 'recent_call';

    public const NUMBER_DEFAULT = 'number_default';

    public function __construct(
        public int $teamId,
        public ?Agent $agent,
        public ?Contact $contact,
        public ?Call $earlierCall,
        /** How it was decided: own_number, recent_call or number_default. */
        public string $matchedBy,
    ) {}

    /** @return array<string, string> only what is known, as text the prompt can use */
    public function variables(): array
    {
        $business = (string) $this->agent?->business_name;
        $name = trim((string) $this->contact?->name);
        $facts = [];

        if ($name !== '') {
            $facts[] = "The caller is {$name}".($this->contact?->company ? ' of '.$this->contact->company : '').'.';
        }
        if ($this->earlierCall) {
            $when = $this->earlierCall->started_at?->diffForHumans() ?? 'recently';
            $facts[] = "{$business} called this person {$when}".($this->earlierCall->summary ? ' and the call was about: '.mb_substr(trim($this->earlierCall->summary), 0, 400) : '').'.';
        }

        $memory = ConversationMemory::about($this->teamId, $this->contact?->id, $this->earlierCall?->id);
        if ($memory !== '') {
            $facts[] = $memory;
        }

        return array_filter([
            'contact_name' => $name,
            'company' => (string) $this->contact?->company,
            'language' => (string) $this->contact?->preferred_language,
            'caller_context' => implode(' ', $facts),
            // A receptionist keeps the greeting its owner wrote; any other agent welcomes a known caller by name.
            'greeting' => $name !== '' && $this->agent && $this->agent->use_case !== 'receptionist'
                ? "Hello {$name}, thank you for calling {$business} back. This is {$this->agent->name}. How can I help you?"
                : '',
        ], fn (string $value) => $value !== '');
    }
}

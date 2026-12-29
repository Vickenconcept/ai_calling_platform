<?php

namespace App\Calling\Calls;

use App\Models\Agent;

/** Builds the agent's system prompt from the structured agent form. */
class PromptBuilder
{
    public function build(Agent $agent, ?string $languageNote = null): string
    {
        $lines = [
            "You are {$agent->name}, a phone agent for {$agent->business_name}.",
            'This call is {{direction}}. If it is inbound, they called you: find out how you can help, and never ask whether it is a good time. If it is outbound, you called them.',
            'What you already know about the person (it may be empty; use it naturally and never read it out): {{caller_context}}',
            'Objective: '.($agent->objective ?: 'Have a short, friendly conversation and find out whether the person is interested.'),
            "Tone: {$agent->personality}. Keep every turn short, natural and spoken (no lists, no markdown).",
            'Always say you are an AI assistant if asked. If the person asks to stop being called, apologise, confirm you will remove them, and end the call.',
            'If you do not know something, say so and say that someone from the team will get back to them. Never guess, and never make up a price, a date, a policy or a promise.',
        ];

        if ($languageNote) {
            $lines[] = $languageNote;
        }
        if ($knowledge = array_filter((array) $agent->knowledge)) {
            $lines[] = "What you know about the business:\n- ".implode("\n- ", $knowledge);
        }
        if ($questions = array_filter((array) $agent->qualification_questions)) {
            $lines[] = "Questions to cover naturally, one at a time:\n- ".implode("\n- ", $questions);
        }
        if ($agent->restrictions) {
            $lines[] = "Never: {$agent->restrictions}";
        }
        if ($agent->transfer_number) {
            $lines[] = 'If the person asks for a human, transfer the call.';
        }

        return implode("\n\n", $lines);
    }
}

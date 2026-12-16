<?php

namespace App\Calling\Agents;

/** Turns a calling job (config/agent_templates) into the words of one line of work (config/industries). */
class AgentLibrary
{
    /** The key for a line of work that is not on the list. */
    public const OTHER = 'other';

    /**
     * Every calling job, written for one line of work.
     *
     * @return array<string, array{label: string, use_case: string, objective: string, opening_line: string, questions: list<string>, facts: list<string>, restrictions: string}>
     */
    public function templates(?string $industry, ?string $occupation = null): array
    {
        $key = $industry && config("industries.{$industry}") ? $industry : 'general';
        $field = config("industries.{$key}");
        $typed = $industry === self::OTHER ? trim((string) $occupation) : '';

        $visit = $field['visit'];
        $words = [
            'an appointment' => (preg_match('/^[aeiou]/i', $visit) ? 'an ' : 'a ').$visit,
            'appointment' => $visit,
        ];

        $facts = array_values(array_filter([
            $typed !== '' ? "Line of work: {$typed}. Use the everyday words of that work." : null,
            $typed === '' && $key !== 'general' ? "Line of work: {$field['label']}. The people you speak to are the business's {$field['person']}s." : null,
            $field['terms'] !== '' ? "Words you will hear and should use correctly: {$field['terms']}." : null,
        ]));

        return array_map(function (array $job) use ($field, $words, $facts) {
            $blank = $job['use_case'] === 'custom';

            return [
                'label' => $job['label'],
                'use_case' => $job['use_case'],
                'objective' => strtr($job['objective'], $words),
                'opening_line' => strtr($job['opening_line'], $words),
                'questions' => $blank ? [] : array_slice(array_values(array_unique([
                    ...array_map(fn (string $q) => strtr($q, $words), $job['questions']),
                    ...$field['questions'],
                ])), 0, 6),
                'facts' => $facts,
                'restrictions' => $field['rules'],
            ];
        }, config('agent_templates'));
    }

    /** @return list<array{key: string, label: string, goals: list<string>}> */
    public function industries(): array
    {
        return array_values(array_map(
            fn (string $key, array $field) => ['key' => $key, 'label' => $field['label'], 'goals' => $field['goals']],
            array_keys(config('industries')),
            config('industries'),
        ));
    }
}

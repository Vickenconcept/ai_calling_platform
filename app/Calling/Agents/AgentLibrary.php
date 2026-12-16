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
     * @param  array<string, array<int, mixed>>  $designed  jobs made for a line of work that is not listed (JobIdeas)
     * @return array<string, array{label: string, tagline: string|null, use_case: string, objective: string, opening_line: string, questions: list<string>, facts: list<string>, restrictions: string}>
     */
    public function templates(?string $industry, ?string $occupation = null, array $designed = []): array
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

        // The jobs as this line of work knows them; an unlisted one has its own, or borrows the general ones.
        $own = $designed ?: (array) config('industry_jobs.'.($industry === self::OTHER ? 'general' : $key));

        return collect(config('agent_templates'))->map(function (array $job, string $kind) use ($own, $field, $words, $facts) {
            $blank = $job['use_case'] === 'custom';
            [$label, $tagline, $objective, $opening, $questions] = $own[$kind] ?? [
                $job['label'],
                null,
                strtr($job['objective'], $words),
                strtr($job['opening_line'], $words),
                array_map(fn (string $q) => strtr($q, $words), $job['questions']),
            ];
            if ($kind === 'payment_reminder' && isset($own[$kind])) {
                $objective .= ' Never pressure or threaten, and never ask for card or bank details.';
            }

            return [
                'label' => $label,
                'tagline' => $tagline,
                'use_case' => $job['use_case'],
                'objective' => $objective,
                'opening_line' => $opening,
                'questions' => $blank ? [] : $questions,
                'facts' => $facts,
                'restrictions' => $field['rules'],
            ];
        })->all();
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

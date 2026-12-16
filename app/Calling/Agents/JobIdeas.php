<?php

namespace App\Calling\Agents;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/** Jobs designed for a typed-in line of work, kept so the same words are only asked about once. */
class JobIdeas
{
    public const KINDS = ['receptionist', 'lead_qualifier', 'appointment_setter', 'reminder', 'payment_reminder', 'survey'];

    /**
     * Empty when the AI service is off or fails: the general jobs are offered then.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: list<string>}>
     */
    public function for(int $teamId, string $occupation): array
    {
        $ideas = $this->cached($occupation);
        if ($ideas || trim($occupation) === '' || blank(config('ai.providers.openai.key'))
            || ! RateLimiter::attempt("job-ideas:{$teamId}", 10, fn () => true, 3600)) {
            return $ideas;
        }

        try {
            $ideas = $this->tidy((new JobDesigner)->prompt('Line of work: '.Str::limit(trim($occupation), 120, ''))['jobs'] ?? []);
        } catch (Throwable $e) {
            report($e);

            return [];
        }
        if ($ideas) {
            Cache::put($this->key($occupation), $ideas, now()->addDays(30));
        }

        return $ideas;
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: list<string>}> */
    public function cached(string $occupation): array
    {
        return Cache::get($this->key($occupation), []);
    }

    private function key(string $occupation): string
    {
        return 'job-ideas:'.md5(Str::lower(trim($occupation)));
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: list<string>}> */
    private function tidy(mixed $jobs): array
    {
        return collect(is_array($jobs) ? $jobs : [])
            // A greeting without both names would not say who is calling.
            ->filter(fn ($job) => in_array($job['kind'] ?? null, self::KINDS, true)
                && filled($job['label'] ?? null) && filled($job['objective'] ?? null)
                && Str::containsAll((string) ($job['opening_line'] ?? ''), ['{{agent_name}}', '{{business_name}}']))
            ->unique('kind')->take(4)
            ->mapWithKeys(fn (array $job) => [$job['kind'] => [
                Str::limit($job['label'], 40, ''),
                Str::limit((string) ($job['tagline'] ?? ''), 70, ''),
                Str::limit($job['objective'], 500, ''),
                Str::limit($job['opening_line'], 300, ''),
                collect($job['questions'] ?? [])->filter()->take(3)->map(fn ($q) => Str::limit((string) $q, 200, ''))->values()->all(),
            ]])->all();
    }
}

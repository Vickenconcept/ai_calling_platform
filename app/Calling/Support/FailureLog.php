<?php

namespace App\Calling\Support;

use App\Models\SystemFailure;
use Illuminate\Support\Str;
use Throwable;
use WeakMap;

/** Keeps a counted list of what is failing, by part of the app, for the administrator. */
class FailureLog
{
    /** Part => words found in the path of the code involved. The first match wins. */
    private const PARTS = [
        'Payments' => ['Payment'],
        'Appointments' => ['Appointment'],
        'Command Center' => ['Insight', 'CallAnaly', 'AnalyseCall', 'WeeklyReport'],
        'Phone numbers' => ['Number'],
        'Webhooks' => ['Webhook', 'ProviderEvent'],
        'Campaigns' => ['Campaign', 'Outbox'],
        'Calls' => ['Call'],
        'Agents' => ['Agent', 'Onboarding', 'JobIdeas'],
        'Email' => ['Mail', 'Notification'],
    ];

    /** How many of the latest times are kept for each failure. */
    private const KEEP = 50;

    /** @var WeakMap<Throwable, true>|null */
    private static ?WeakMap $seen = null;

    /** Never throws: recording a failure must not cause another. */
    public static function record(Throwable $e, ?string $part = null): void
    {
        try {
            self::$seen ??= new WeakMap;
            if (isset(self::$seen[$e])) {
                return;
            }
            self::$seen[$e] = true;

            $location = self::location($e);
            $part ??= self::part($e);
            // Ids, numbers and times differ each time; the same fault must count as one.
            $fingerprint = sha1($part.'|'.$e::class.'|'.$location.'|'.preg_replace('/\d+/', '#', Str::limit($e->getMessage(), 120)));
            $context = FailureContext::of($e);
            $latest = [
                'message' => Str::limit($e->getMessage() ?: class_basename($e), 497),
                'team_id' => $context['team_id'],
                'last_seen_at' => now(),
                'resolved_at' => null,
            ];

            $failure = SystemFailure::query()->firstOrCreate(['fingerprint' => $fingerprint], [...$latest, 'part' => $part, 'location' => $location]);
            if (! $failure->wasRecentlyCreated) {
                $failure->increment('times', 1, $latest);
            }

            $hit = $failure->hits()->create([...$context, 'message' => $latest['message']]);
            if ($failure->times % self::KEEP === 0) {
                $oldest = $failure->hits()->latest('id')->skip(self::KEEP - 1)->value('id');
                $failure->hits()->where('id', '<', $oldest ?? $hit->id)->delete();
            }
        } catch (Throwable) {
            // The log file still has it.
        }
    }

    /** The first line of our own code involved, so vendor frames do not hide where it happened. */
    private static function location(Throwable $e): string
    {
        foreach ([['file' => $e->getFile(), 'line' => $e->getLine()], ...$e->getTrace()] as $frame) {
            $file = str_replace('\\', '/', (string) ($frame['file'] ?? ''));
            $base = str_replace('\\', '/', base_path()).'/';
            if (str_starts_with($file, $base.'app/') && ! str_contains($file, 'Resilience')) {
                return Str::limit(substr($file, strlen($base)).':'.($frame['line'] ?? 0), 197);
            }
        }

        return Str::limit(class_basename($e->getFile()).':'.$e->getLine(), 197);
    }

    private static function part(Throwable $e): string
    {
        $paths = self::location($e).' '.implode(' ', array_column($e->getTrace(), 'file'));
        // Our own frame says most; the rest of the trace is only asked when it says nothing.
        foreach ([self::location($e), $paths] as $text) {
            foreach (self::PARTS as $part => $words) {
                if (Str::contains(str_replace(base_path(), '', $text), $words)) {
                    return $part;
                }
            }
        }

        return 'Other';
    }
}

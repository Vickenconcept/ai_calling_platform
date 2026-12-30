<?php

namespace App\Calling\Insights;

use App\Calling\Alerts\AppAlerts;
use App\Calling\Appointments\AppointmentBook;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\CallInsight;
use App\Models\Team;
use App\Notifications\UrgentCall;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Reads a finished call once, within what the admin allows and what the workspace agreed to. */
class CallAnalysis
{
    private const ALERTS_PER_DAY = 5;

    public function __construct(private readonly AppointmentBook $book) {}

    public function allows(Call $call): bool
    {
        return $call->analysed_at === null
            && $this->switchedOn($call->team_id)
            && $this->callerLines($call) !== []
            && $this->usedThisMonth($call->team_id) < (int) config('calling.analysis.monthly_limit');
    }

    public function usedThisMonth(int $teamId): int
    {
        return Call::withoutGlobalScopes()->where('team_id', $teamId)->where('analysed_at', '>=', now()->startOfMonth())->count();
    }

    public function analyse(Call $call): void
    {
        if (! $this->allows($call)) {
            return;
        }

        [$business, $lineOfWork] = $this->about($call->team_id, $call->agent()->withoutGlobalScopes()->value('business_name'));
        $topics = CallInsight::withoutGlobalScopes()->where('team_id', $call->team_id)
            ->select('topic')->groupBy('topic')->orderByRaw('count(*) desc')->limit(40)->pluck('topic')->all();

        $calledAt = $call->created_at->copy()->setTimezone($this->book->timezone($call->team_id));

        $found = (new CallAnalyst($business, $lineOfWork, $topics, $calledAt))->prompt("Transcript:\n".$call->transcript);

        $said = $this->normalise(implode(' ', $this->callerLines($call)));
        // Words the caller never said are dropped, so every point can be traced back to the call.
        $items = collect($found['items'] ?? [])->filter(function (array $item) use ($said) {
            $quote = $this->normalise((string) ($item['quote'] ?? ''));

            return $quote !== '' && str_contains($said, $quote)
                && in_array($item['kind'] ?? null, CallInsight::KINDS, true);
        })->take(10);

        $stored = DB::transaction(function () use ($call, $found, $items) {
            // Claimed first, so a job running twice cannot store the findings twice.
            $claimed = Call::withoutGlobalScopes()->whereKey($call->id)->whereNull('analysed_at')->update([
                'analysed_at' => now(),
                'mood' => in_array($found['mood'] ?? null, ['happy', 'neutral', 'unhappy'], true) ? $found['mood'] : 'neutral',
                'urgent' => (bool) ($found['urgent'] ?? false),
            ]);
            if (! $claimed) {
                return false;
            }

            foreach ($items as $item) {
                CallInsight::withoutGlobalScopes()->create([
                    'team_id' => $call->team_id,
                    'call_id' => $call->id,
                    'kind' => $item['kind'],
                    'topic' => Str::limit(Str::lower(trim((string) $item['topic'])), 77),
                    'detail' => Str::limit(trim((string) $item['detail']), 297),
                    'quote' => trim((string) $item['quote']),
                    'severity' => in_array($item['severity'] ?? null, CallInsight::SEVERITIES, true) ? $item['severity'] : 'low',
                    'occurred_at' => $call->created_at,
                ]);
            }

            return true;
        });

        // Saved apart, so trouble here never loses what was found on the call.
        if ($stored) {
            rescue(fn () => $this->book->record($call, (array) ($found['appointment'] ?? [])));
        }

        if ($stored && ($found['urgent'] ?? false)) {
            app(AppAlerts::class)->callEnded($call->refresh());
            $this->alert($call, $items->pluck('detail')->map(fn ($d) => (string) $d)->values()->all());
        }
    }

    /** Tells the owner straight away, a handful of times a day at most. @param  list<string>  $points */
    private function alert(Call $call, array $points): void
    {
        $settings = CallingSetting::forTeam($call->team_id)->refresh();
        $today = Call::withoutGlobalScopes()->where('team_id', $call->team_id)->where('is_test', false)
            ->where('urgent', true)->where('analysed_at', '>=', now()->startOfDay())->count();

        if ($call->is_test || ! $settings->urgent_alerts_enabled || $today > self::ALERTS_PER_DAY) {
            return;
        }

        Team::query()->find($call->team_id)?->owner()?->notify(new UrgentCall($call, $points));
    }

    /** @return array{0: string, 1: string|null} the business's name and line of work */
    public function about(int $teamId, ?string $business = null): array
    {
        $team = Team::query()->findOrFail($teamId);
        $profile = $team->setup_profile ?? [];

        return [
            $business ?? $profile['business_name'] ?? $team->name,
            $profile['occupation'] ?? config('industries.'.($profile['industry'] ?? 'general').'.label'),
        ];
    }

    /** Whether this workspace may send anything to the AI service at all. */
    public function switchedOn(int $teamId): bool
    {
        return filled(config('ai.providers.openai.key'))
            && (int) config('calling.analysis.monthly_limit') > 0
            && CallingSetting::forTeam($teamId)->analysis_enabled !== false;
    }

    /** @return list<string> */
    private function callerLines(Call $call): array
    {
        preg_match_all('/^User: (.+)$/m', (string) $call->transcript, $matches);

        return $matches[1];
    }

    private function normalise(string $text): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', Str::lower($text)));
    }
}

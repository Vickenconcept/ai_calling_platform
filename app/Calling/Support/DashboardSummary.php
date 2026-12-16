<?php

namespace App\Calling\Support;

use App\Calling\Numbers\CallingNumbers;
use App\Calling\Tenancy\TenantContext;
use App\Models\Agent;
use App\Models\Call;
use App\Models\Campaign;
use App\Models\Contact;
use Illuminate\Database\Eloquent\Builder;

class DashboardSummary
{
    public function __construct(
        private readonly CallingNumbers $numbers,
        private readonly TenantContext $tenant,
    ) {}

    private const DAYS = 30;

    private const NOT_ANSWERED = ['no_answer', 'voicemail', 'failed'];

    /** @return array{stats: array<string, int>, setup: array<string, int|bool>, chart: array<string, mixed>, activity: list<array<string, mixed>>} */
    public function forCurrentWorkspace(): array
    {
        $calls = Call::query()->countsAsCall()->where('created_at', '>=', now()->subDays(7));

        return [
            'stats' => [
                'calls_7d' => (clone $calls)->count(),
                'answered_7d' => (clone $calls)->whereNotIn('outcome', self::NOT_ANSWERED)->whereNotNull('outcome')->count(),
                'interested_7d' => (clone $calls)->whereIn('outcome', ['interested', 'appointment_booked', 'callback_requested'])->count(),
                'opt_outs_7d' => (clone $calls)->where('outcome', 'opted_out')->count(),
                'live' => Call::query()->active()->count(),
            ],
            'setup' => [
                'agents' => Agent::query()->where('status', 'published')->count(),
                // Includes the shared numbers, so a new workspace has nothing to set up here.
                'numbers' => $this->numbers->available((int) $this->tenant->id())->count(),
                'contacts' => Contact::query()->count(),
                'campaigns_running' => Campaign::query()->where('status', 'running')->count(),
                'tested' => Call::query()->where('is_test', true)->exists(),
            ],
            'chart' => $this->chart(),
            'activity' => $this->activity(),
        ];
    }

    /**
     * Calls per day over the last month, oldest first, with quiet days as zero.
     *
     * @return array{days: list<string>, calls: list<int>, answered: list<int>, interested: list<int>}
     */
    private function chart(): array
    {
        $from = now()->subDays(self::DAYS - 1)->startOfDay();
        $perDay = fn (Builder $query) => $query->where('created_at', '>=', $from)
            ->selectRaw('date(created_at) as day, count(*) as total')->groupBy('day')->pluck('total', 'day');

        $calls = $perDay(Call::query()->countsAsCall());
        $answered = $perDay(Call::query()->countsAsCall()->whereNotNull('outcome')->whereNotIn('outcome', self::NOT_ANSWERED));
        $interested = $perDay(Call::query()->countsAsCall()->whereIn('outcome', ['interested', 'appointment_booked', 'callback_requested']));

        $chart = ['days' => [], 'calls' => [], 'answered' => [], 'interested' => []];
        for ($offset = 0; $offset < self::DAYS; $offset++) {
            $date = $from->copy()->addDays($offset);
            $key = $date->toDateString();
            $chart['days'][] = $date->format('M j');
            $chart['calls'][] = (int) ($calls[$key] ?? 0);
            $chart['answered'][] = (int) ($answered[$key] ?? 0);
            $chart['interested'][] = (int) ($interested[$key] ?? 0);
        }

        return $chart;
    }

    /** @return list<array{id: int, name: string, result: string, test: bool, at: string|null}> */
    private function activity(): array
    {
        return Call::query()->with('contact:id,name')->latest('id')->limit(6)->get()
            ->map(fn (Call $call) => [
                'id' => $call->id,
                'name' => (string) ($call->is_test ? 'Test call' : ($call->contact?->name ?: $call->to_number)),
                'result' => (string) ($call->outcome ?: $call->status),
                'test' => (bool) $call->is_test,
                'at' => $call->created_at?->toIso8601String(),
            ])->values()->all();
    }
}

<?php

namespace App\Calling\Numbers;

use App\Calling\Enums\ProviderKind;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Support\PhoneRegions;
use App\Models\Call;
use App\Models\PhoneNumber;
use Illuminate\Database\Eloquent\Collection;

/**
 * Which numbers a workspace calls from. Everyone uses the platform's shared numbers, so a new
 * workspace can call without setting anything up. A workspace with its own working number uses that.
 */
class CallingNumbers
{
    public function __construct(
        private readonly NumberRouting $routing,
        private readonly ProviderRegistry $registry,
    ) {}

    /** @return Collection<int, PhoneNumber> */
    public function available(int $teamId): Collection
    {
        $own = PhoneNumber::withoutGlobalScopes()->where('team_id', $teamId)->where('status', 'active')
            // A number whose rent is unpaid rests until there is credit; calls use the shared lines meanwhile.
            ->whereNull('rent_overdue_since')->orderBy('id')->get();

        return $own->isNotEmpty() ? $own : $this->shared($teamId);
    }

    /**
     * Every line a workspace's calls can leave from: its own numbers first, then the shared ones for the
     * countries its own cannot reach.
     *
     * @return Collection<int, PhoneNumber>
     */
    public function lines(int $teamId): Collection
    {
        return $this->available($teamId)->merge($this->shared($teamId))->values();
    }

    /**
     * The numbers a page may offer. A shared number is the platform's, so only the admin is told what it is.
     *
     * @return list<array{id: int, e164: string|null, label: string|null, shared: bool}>
     */
    public function choices(int $teamId, bool $admin): array
    {
        return $this->available($teamId)->map(function (PhoneNumber $number) use ($admin) {
            $visible = $admin || ! $number->shared;

            return ['id' => $number->id, 'e164' => $visible ? $number->e164 : null, 'label' => $visible ? $number->label : null, 'shared' => (bool) $number->shared];
        })->values()->all();
    }

    /** @return Collection<int, PhoneNumber> */
    public function shared(int $teamId): Collection
    {
        if (! config('calling.numbers.shared_enabled')) {
            return new Collection;
        }
        // Shared numbers live in the platform's voice account, which a workspace using its own cannot dial from.
        if ($this->registry->configFor($teamId, ProviderKind::VoiceAgent, config('calling.default_voice_provider'))->isByo()) {
            return new Collection;
        }

        return PhoneNumber::withoutGlobalScopes()->where('shared', true)->where('status', 'active')->orderBy('id')->get();
    }

    /**
     * The number a call to $to leaves from. A workspace's own number that can reach the country always comes first,
     * so buying one changes over agents and running campaigns by itself; a shared line is used only for countries
     * its own cannot call. Among those, the chosen one while it has room; if it is full and shared,
     * another shared number that can reach that country and has room; otherwise the least busy one.
     * A workspace's own number is never swapped for another workspace's: it waits for its own room.
     * The caller checks hasRoom() and holds the call back when even the best number is full.
     */
    public function forCall(int $teamId, ?int $preferredId, string $to, ?Collection $available = null): ?PhoneNumber
    {
        $available ??= $this->lines($teamId);
        $country = PhoneRegions::country($to);
        $able = $available->filter(fn (PhoneNumber $number) => $this->routing->canCall($number->telephony_provider, $country));
        if ($able->isEmpty()) {
            // With none able, the compliance check is handed one anyway and says why the call is blocked.
            return $available->first();
        }
        $own = $able->where('team_id', $teamId);
        $able = $own->isNotEmpty() ? $own : $able;

        $load = $this->load($available);
        $chosen = $able->firstWhere('id', $preferredId);
        if ($chosen && ($this->room($chosen, $load) > 0 || $chosen->team_id === $teamId)) {
            return $chosen;
        }

        // Those with room first, then the one carrying the least compared with what it can carry.
        return $able->sortBy(fn (PhoneNumber $number) => [
            $this->room($number, $load) > 0 ? 0 : 1,
            round(($load[$number->e164] ?? 0) / max(1, $this->capacity($number)), 4),
            $number->id,
        ])->first();
    }

    /** How many calls this number may carry at once. */
    public function capacity(PhoneNumber $number): int
    {
        $own = (int) $number->max_concurrent;

        return $own > 0 ? $own : (int) config('calling.numbers.capacity.'.$number->telephony_provider.'.concurrent', config('calling.numbers.capacity.default.concurrent', 20));
    }

    /** Whether one more call can start on this number now. */
    public function hasRoom(PhoneNumber $number): bool
    {
        return $this->room($number, $this->load(new Collection([$number]))) > 0;
    }

    /** Calls going out or on the line right now, for a number. */
    public function inUse(PhoneNumber $number): int
    {
        return $this->load(new Collection([$number]))[$number->e164] ?? 0;
    }

    /**
     * How many seconds to hold a new call so that calls on one number start one after another, not all in
     * the same second. Counts the calls already waiting to be dialed from it.
     */
    public function startDelay(PhoneNumber $number): int
    {
        $gap = (int) config('calling.numbers.capacity.'.$number->telephony_provider.'.gap_seconds', config('calling.numbers.capacity.default.gap_seconds', 1));
        $waiting = Call::withoutGlobalScopes()->where('from_number', $number->e164)->where('status', 'queued')->whereNull('provider_call_id')->count();

        return max(0, $waiting - 1) * max(0, $gap);
    }

    /**
     * @param  Collection<int, PhoneNumber>  $numbers
     * @return array<string, int> calls in flight by number
     */
    private function load(Collection $numbers): array
    {
        return Call::withoutGlobalScopes()->active()->whereIn('from_number', $numbers->pluck('e164'))
            ->selectRaw('from_number, count(*) as total')->groupBy('from_number')->pluck('total', 'from_number')->map(fn ($n) => (int) $n)->all();
    }

    /** @param  array<string, int>  $load */
    private function room(PhoneNumber $number, array $load): int
    {
        return $this->capacity($number) - ($load[$number->e164] ?? 0);
    }
}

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
        $own = PhoneNumber::withoutGlobalScopes()->where('team_id', $teamId)->where('status', 'active')->orderBy('id')->get();

        return $own->isNotEmpty() ? $own : $this->shared($teamId);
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
     * The number a call to $to leaves from: the chosen one while the workspace may still use it,
     * otherwise the least busy one that can reach that country. Null when there is nothing to call from.
     */
    public function forCall(int $teamId, ?int $preferredId, string $to, ?Collection $available = null): ?PhoneNumber
    {
        $available ??= $this->available($teamId);
        $chosen = $available->firstWhere('id', $preferredId);
        if ($chosen) {
            return $chosen;
        }

        $country = PhoneRegions::country($to);
        $able = $available->filter(fn (PhoneNumber $number) => $this->routing->canCall($number->telephony_provider, $country));
        if ($able->count() < 2) {
            // With none able, the compliance check is handed one anyway and says why the call is blocked.
            return $able->first() ?? $available->first();
        }

        $busy = Call::withoutGlobalScopes()->active()->whereIn('from_number', $able->pluck('e164'))
            ->selectRaw('from_number, count(*) as total')->groupBy('from_number')->pluck('total', 'from_number');

        return $able->sortBy(fn (PhoneNumber $number) => [(int) ($busy[$number->e164] ?? 0), $number->id])->first();
    }

    /** The shared number a workspace is calling from, null when it has one of its own. */
    public function sharedInUse(int $teamId): ?PhoneNumber
    {
        return $this->available($teamId)->first(fn (PhoneNumber $n) => $n->team_id !== $teamId);
    }
}

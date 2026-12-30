<?php

namespace App\Calling\Mobile;

use App\Calling\Enums\ConsentStatus;
use App\Models\CallingSetting;
use App\Models\Contact;
use App\Models\Suppression;
use Illuminate\Support\Collection;

/** Contacts as the phone app shows them. */
class ContactCards
{
    /** What the app may ask for, and what it is told back. */
    public const REASONS = ['asked_to_stop' => 'Asked us to stop', 'team' => 'Blocked by your team', 'manual' => 'Blocked by your team'];

    /**
     * @param  iterable<Contact>  $contacts
     * @return list<array<string, mixed>>
     */
    public function cards(int $teamId, iterable $contacts): array
    {
        $contacts = \Illuminate\Database\Eloquent\Collection::make($contacts)->load('lists:contact_lists.id')
            ->loadCount(['calls' => fn ($q) => $q->where('is_test', false)->where('status', '!=', 'cancelled')]);
        $zone = CallingSetting::forTeam($teamId)->localTimezone();
        /** @var Collection<string, Suppression> $blocks */
        $blocks = Suppression::query()->whereIn('phone_e164', $contacts->pluck('phone_e164')->all())->get()->keyBy('phone_e164');

        return $contacts->map(function (Contact $c) use ($blocks, $zone) {
            $block = $blocks->get($c->phone_e164);
            $blocked = $block || $c->do_not_call || $c->consent_status === ConsentStatus::Revoked->value;
            $list = $c->lists->min('id');

            return [
                'id' => (string) $c->id,
                'name' => $c->name ?: $c->phone_e164,
                'phone' => $c->phone_e164,
                'photoUrl' => null,
                'listId' => $list ? (string) $list : null,
                'calls' => (int) $c->calls_count,
                'consentOn' => $c->consent_status === ConsentStatus::Granted->value ? $c->consent_at?->copy()->setTimezone($zone)->toDateString() : null,
                'blocked' => $blocked ? [
                    'reason' => self::REASONS[$block?->reason] ?? 'Opted out',
                    'on' => ($block?->created_at ?? $c->consent_at ?? $c->updated_at)->copy()->setTimezone($zone)->toDateString(),
                ] : null,
            ];
        })->values()->all();
    }

    /** @return array<string, mixed> */
    public function card(Contact $contact): array
    {
        return $this->cards($contact->team_id, [$contact->refresh()])[0];
    }
}

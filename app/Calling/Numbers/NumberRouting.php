<?php

namespace App\Calling\Numbers;

use App\Calling\Enums\ProviderKind;
use App\Calling\Registry\ProviderRegistry;

/** Which carriers are offered for numbers in a country (config calling.numbers.routing). */
class NumberRouting
{
    public function __construct(private readonly ProviderRegistry $registry) {}

    /** @return list<string> */
    public function carriersFor(string $country): array
    {
        $keys = config('calling.numbers.routing.countries.'.strtoupper($country))
            ?? ($this->sells((string) config('calling.numbers.main_carrier'), $country)
                ? [config('calling.numbers.main_carrier')]
                : config('calling.numbers.routing.default', []));
        // The sandbox is offered while it is the platform default, so the flow can be tried without keys.
        if (config('calling.default_telephony_provider') === 'fake') {
            $keys = ['fake', ...$keys];
        }

        return array_values(array_filter($keys, fn (string $key) => $this->registry->has(ProviderKind::Telephony, $key)));
    }

    /** Whether a number in this country can be bought online now, or has to be set up by hand. */
    public function sellsOnline(string $country): bool
    {
        foreach ($this->carriersFor($country) as $key) {
            $carrier = $this->registry->telephony($key);
            if ($carrier->capabilities()['purchase'] && $carrier->configured()) {
                return true;
            }
        }

        return false;
    }

    /** A carrier that lists no countries sells wherever it is asked. */
    private function sells(string $key, string $country): bool
    {
        if (! $this->registry->has(ProviderKind::Telephony, $key)) {
            return false;
        }
        $countries = $this->registry->telephony($key)->capabilities()['countries'];

        return $countries === [] || in_array(strtoupper($country), $countries, true);
    }

    /** Whether a number from this carrier may dial into a country that is restricted to certain carriers. */
    public function canCall(string $carrierKey, ?string $country): bool
    {
        $allowed = config('calling.numbers.routing.countries.'.strtoupper((string) $country));

        return $allowed === null || $carrierKey === 'fake' || in_array($carrierKey, $allowed, true) || $this->servesByHand($carrierKey, $country);
    }

    /** A carrier whose numbers are added by hand (it sells none) may call the countries it serves. */
    private function servesByHand(string $carrierKey, ?string $country): bool
    {
        if (! $this->registry->has(ProviderKind::Telephony, $carrierKey)) {
            return false;
        }
        $capabilities = $this->registry->telephony($carrierKey)->capabilities();

        return ! $capabilities['purchase'] && in_array(strtoupper((string) $country), $capabilities['countries'], true);
    }

    /** @return array{default: list<string>, countries: array<string, list<string>>} */
    public function map(): array
    {
        $main = (string) config('calling.numbers.main_carrier');
        // A main carrier limited to some countries gets its own entry for each.
        $countries = array_values(array_unique([
            ...array_keys((array) config('calling.numbers.routing.countries', [])),
            ...($this->registry->has(ProviderKind::Telephony, $main) ? $this->registry->telephony($main)->capabilities()['countries'] : []),
        ]));

        return [
            'default' => $this->carriersFor('*'),
            'countries' => array_combine($countries, array_map($this->carriersFor(...), $countries)),
        ];
    }
}

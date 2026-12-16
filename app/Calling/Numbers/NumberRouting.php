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
        $keys = config('calling.numbers.routing.countries.'.strtoupper($country)) ?? config('calling.numbers.routing.default', []);
        // The sandbox is offered while it is the platform default, so the flow can be tried without keys.
        if (config('calling.default_telephony_provider') === 'fake') {
            $keys = ['fake', ...$keys];
        }

        return array_values(array_filter($keys, fn (string $key) => $this->registry->has(ProviderKind::Telephony, $key)));
    }

    /** Whether a number from this carrier may dial into a country that is restricted to certain carriers. */
    public function canCall(string $carrierKey, ?string $country): bool
    {
        $allowed = config('calling.numbers.routing.countries.'.strtoupper((string) $country));

        return $allowed === null || $carrierKey === 'fake' || in_array($carrierKey, $allowed, true);
    }

    /** @return array{default: list<string>, countries: array<string, list<string>>} */
    public function map(): array
    {
        $countries = array_keys((array) config('calling.numbers.routing.countries', []));

        return [
            'default' => $this->carriersFor('*'),
            'countries' => array_combine($countries, array_map($this->carriersFor(...), $countries)),
        ];
    }
}

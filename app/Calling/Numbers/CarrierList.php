<?php

namespace App\Calling\Numbers;

use App\Calling\Enums\ProviderKind;
use App\Calling\Registry\ProviderRegistry;

class CarrierList
{
    public function __construct(private readonly ProviderRegistry $registry) {}

    /** @return list<array{key: string, label: string|null, capabilities: array<string, mixed>, ready: bool}> */
    public function for(int $teamId, bool $named): array
    {
        return array_values(array_map(function (string $key) use ($teamId, $named) {
            $carrier = $this->registry->telephony($key, $this->registry->configFor($teamId, ProviderKind::Telephony, $key));

            return [
                'key' => $key, 'label' => $named ? $carrier->label() : null,
                'capabilities' => $carrier->capabilities(), 'ready' => $carrier->configured(),
            ];
        }, $this->registry->keys(ProviderKind::Telephony)));
    }
}

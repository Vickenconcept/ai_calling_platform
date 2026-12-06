<?php

namespace App\Calling\Data;

/**
 * What an adapter needs to talk to its vendor. Resolved per tenant: either the
 * tenant's own credentials (mode "byo") or the platform's (mode "managed").
 */
final readonly class ProviderConfig
{
    /**
     * @param  array<string, mixed>  $credentials
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        public string $mode = 'managed',
        public array $credentials = [],
        public array $options = [],
    ) {}

    public function credential(string $key, ?string $default = null): ?string
    {
        $value = $this->credentials[$key] ?? $default;

        return is_string($value) && $value !== '' ? $value : $default;
    }

    public function option(string $key, mixed $default = null): mixed
    {
        return $this->options[$key] ?? $default;
    }

    public function isByo(): bool
    {
        return $this->mode === 'byo';
    }
}

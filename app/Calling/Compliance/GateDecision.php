<?php

namespace App\Calling\Compliance;

/** allow = dial now, block = never dial this contact (for this campaign), defer = try again later. */
final readonly class GateDecision
{
    private function __construct(public string $type, public ?string $reason = null) {}

    public static function allow(): self
    {
        return new self('allow');
    }

    public static function block(string $reason): self
    {
        return new self('block', $reason);
    }

    public static function defer(string $reason): self
    {
        return new self('defer', $reason);
    }

    public function allowed(): bool
    {
        return $this->type === 'allow';
    }

    public function blocked(): bool
    {
        return $this->type === 'block';
    }

    public function deferred(): bool
    {
        return $this->type === 'defer';
    }
}

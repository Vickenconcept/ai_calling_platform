<?php

namespace App\Http\Resources;

use App\Models\Call;
use App\Models\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Call */
class CallResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'outcome' => $this->outcome,
            'direction' => $this->direction,
            'is_test' => $this->is_test,
            'to_number' => $this->to_number,
            /** The workspace's own number the call used. `null` when it went through one of the platform's lines. */
            'from_number' => $this->ownNumber($request),
            'duration_seconds' => $this->duration_seconds,
            'summary' => $this->summary,
            'started_at' => $this->started_at,
            'ended_at' => $this->ended_at,
            'created_at' => $this->created_at,
            'contact' => $this->whenLoaded('contact', fn () => $this->contact?->only(['id', 'name'])),
            'agent' => $this->whenLoaded('agent', fn () => $this->agent?->only(['id', 'name'])),
            'campaign' => $this->whenLoaded('campaign', fn () => $this->campaign?->only(['id', 'name'])),
        ];
    }

    /** A shared line is the platform's and is never named. The workspace's own numbers are read once per request. */
    private function ownNumber(Request $request): ?string
    {
        if (! $request->attributes->has('own_numbers')) {
            $request->attributes->set('own_numbers', PhoneNumber::query()->where('shared', false)->pluck('e164')->all());
        }

        return in_array($this->from_number, $request->attributes->get('own_numbers'), true) ? $this->from_number : null;
    }
}

<?php

namespace App\Http\Resources;

use App\Models\Call;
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
            'from_number' => $this->from_number,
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
}

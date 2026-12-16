<?php

namespace App\Http\Resources;

use App\Models\Campaign;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Campaign */
class CampaignResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'status' => $this->status,
            'agent_id' => $this->agent_id,
            'phone_number_id' => $this->phone_number_id,
            'timezone' => $this->timezone,
            'calling_hours_start' => $this->calling_hours_start,
            'calling_hours_end' => $this->calling_hours_end,
            'calling_days' => $this->calling_days,
            'max_concurrent' => $this->max_concurrent,
            'daily_call_limit' => $this->daily_call_limit,
            'calls_per_minute' => $this->calls_per_minute,
            'max_attempts' => $this->max_attempts,
            'retry_interval_minutes' => $this->retry_interval_minutes,
            'starts_at' => $this->starts_at,
            'agent' => $this->whenLoaded('agent', fn () => $this->agent?->only(['id', 'name'])),
            'total' => $this->whenCounted('total'),
            'pending' => $this->whenCounted('pending'),
            'completed' => $this->whenCounted('completed'),
        ];
    }
}

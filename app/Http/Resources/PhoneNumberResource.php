<?php

namespace App\Http\Resources;

use App\Models\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PhoneNumber */
class PhoneNumberResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'e164' => $this->e164,
            'label' => $this->label,
            'country' => $this->country,
            'status' => $this->status,
            'monthly_cost_cents' => $this->monthly_cost_cents,
            'inbound_agent_id' => $this->inbound_agent_id,
            'last_error' => $this->last_error,
        ];
    }
}

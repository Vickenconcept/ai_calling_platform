<?php

namespace App\Http\Resources;

use App\Models\Agent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Agent */
class AgentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'business_name' => $this->business_name,
            'use_case' => $this->use_case,
            'objective' => $this->objective,
            'voice_profile_id' => $this->voice_profile_id,
            'opening_line' => $this->opening_line,
            'knowledge' => $this->knowledge,
            'qualification_questions' => $this->qualification_questions,
            'restrictions' => $this->restrictions,
            'transfer_number' => $this->transfer_number,
            'personality' => $this->personality,
            'speaking_speed' => $this->speaking_speed,
            'status' => $this->status,
            'version' => $this->version,
            'published_at' => $this->published_at,
        ];
    }
}

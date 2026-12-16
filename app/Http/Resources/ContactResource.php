<?php

namespace App\Http\Resources;

use App\Models\Contact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Contact */
class ContactResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone_e164' => $this->phone_e164,
            'email' => $this->email,
            'company' => $this->company,
            'country' => $this->country,
            'consent_status' => $this->consent_status,
            'do_not_call' => $this->do_not_call,
            'created_at' => $this->created_at,
        ];
    }
}

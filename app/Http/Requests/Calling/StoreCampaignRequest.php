<?php

namespace App\Http\Requests\Calling;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Pace and retries are not asked for: the admin sets them for every account (see CampaignLimits),
 * and anything sent for them is ignored.
 */
class StoreCampaignRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:191'],
            'agent_id' => ['required', 'integer'],
            // Why it is calling, told to the agent on every call.
            'brief' => ['nullable', 'string', 'max:1000'],
            // Left out, each call picks a number by itself.
            'phone_number_id' => ['nullable', 'integer'],
            'timezone' => ['required', 'timezone'],
            'calling_hours_start' => ['required', 'date_format:H:i'],
            'calling_hours_end' => ['required', 'date_format:H:i', 'after:calling_hours_start'],
            'calling_days' => ['required', 'array', 'min:1'], 'calling_days.*' => ['integer', 'between:1,7'],
            'starts_at' => ['nullable', 'date'],
            'all_contacts' => ['sometimes', 'boolean'],
            // Off unless asked for: each campaign calls everyone chosen for it.
            'skip_other_campaigns' => ['sometimes', 'boolean'],
            'contact_list_ids' => ['sometimes', 'array', 'max:100'], 'contact_list_ids.*' => ['integer'],
            'contact_ids' => ['sometimes', 'array', 'max:1000'], 'contact_ids.*' => ['integer'],
        ];
    }
}

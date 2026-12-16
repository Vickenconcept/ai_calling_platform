<?php

namespace App\Http\Requests\Calling;

use Illuminate\Foundation\Http\FormRequest;

class StoreCampaignRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:191'],
            'agent_id' => ['required', 'integer'],
            // Left out, each call picks a number by itself.
            'phone_number_id' => ['nullable', 'integer'],
            'timezone' => ['required', 'timezone'],
            'calling_hours_start' => ['required', 'date_format:H:i'],
            'calling_hours_end' => ['required', 'date_format:H:i', 'after:calling_hours_start'],
            'calling_days' => ['required', 'array', 'min:1'], 'calling_days.*' => ['integer', 'between:1,7'],
            'max_concurrent' => ['required', 'integer', 'between:1,50'],
            'daily_call_limit' => ['required', 'integer', 'between:1,10000'],
            'calls_per_minute' => ['required', 'integer', 'between:1,120'],
            'max_attempts' => ['required', 'integer', 'between:1,10'],
            'retry_interval_minutes' => ['required', 'integer', 'between:5,10080'],
            'starts_at' => ['nullable', 'date'],
            'all_contacts' => ['sometimes', 'boolean'],
        ];
    }
}

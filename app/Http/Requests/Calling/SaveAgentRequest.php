<?php

namespace App\Http\Requests\Calling;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveAgentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:191'],
            'business_name' => ['required', 'string', 'max:191'],
            'use_case' => ['required', 'string', 'max:60'],
            'objective' => ['nullable', 'string', 'max:2000'],
            'voice_profile_id' => ['nullable', 'string', 'max:60'],
            'opening_line' => ['nullable', 'string', 'max:500'],
            'transfer_number' => ['nullable', 'string', 'max:32', 'regex:/^\+[1-9]\d{6,14}$/'],
            'knowledge' => ['nullable', 'array', 'max:60'],
            'knowledge.*' => ['string', 'max:500'],
            'qualification_questions' => ['nullable', 'array', 'max:12'],
            'qualification_questions.*' => ['string', 'max:300'],
            'restrictions' => ['nullable', 'string', 'max:1000'],
            'personality' => ['sometimes', Rule::in(['professional', 'friendly', 'consultative', 'energetic'])],
            'speaking_speed' => ['sometimes', Rule::in(['slow', 'normal', 'fast'])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['transfer_number.regex' => 'Enter the number with + and the country code.'];
    }
}

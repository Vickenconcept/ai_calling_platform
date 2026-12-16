<?php

namespace App\Calling\Support;

use App\Models\CallingSetting;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The settings a workspace changes for itself, from the web app or the phone. */
class WorkspaceSettings
{
    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'country' => ['sometimes', 'nullable', 'string', Rule::in(array_keys(config('countries')))],
            'kill_switch' => ['sometimes', 'boolean'], 'recording_enabled' => ['sometimes', 'boolean'],
            'analysis_enabled' => ['sometimes', 'boolean'],
            'appointment_reminders_enabled' => ['sometimes', 'boolean'], 'weekly_report_enabled' => ['sometimes', 'boolean'], 'urgent_alerts_enabled' => ['sometimes', 'boolean'],
            'test_number' => ['nullable', 'string', 'max:32'], 'confirm_test_number' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data  Validated against rules().
     *
     * @throws ValidationException
     */
    public function update(int $teamId, array $data): CallingSetting
    {
        $settings = CallingSetting::forTeam($teamId);

        if (array_key_exists('test_number', $data)) {
            $number = $data['test_number'] ? PhoneRegions::normalize($data['test_number'], $data['country'] ?? $settings->country) : null;
            if ($data['test_number'] && ! $number) {
                throw ValidationException::withMessages(['test_number' => 'Enter your phone number in international format.']);
            }
            $confirmed = filter_var($data['confirm_test_number'] ?? false, FILTER_VALIDATE_BOOL);
            // A new or changed number is only usable once the owner confirms it is their own.
            $changed = $number !== $settings->test_number;
            $settings->test_number = $number;
            if ($number === null || ($changed && ! $confirmed)) {
                $settings->test_number_confirmed_at = null;
            } elseif ($confirmed) {
                $settings->test_number_confirmed_at = now();
            }
        }
        $settings->fill(collect($data)->only(['country', 'kill_switch', 'recording_enabled', 'analysis_enabled', 'weekly_report_enabled', 'urgent_alerts_enabled', 'appointment_reminders_enabled'])->all())->save();

        return $settings;
    }
}

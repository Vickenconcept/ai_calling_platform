<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Support\PhoneRegions;
use App\Http\Controllers\Controller;
use App\Models\CallingSetting;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    public function update(Request $request)
    {
        $d = $request->validate([
            'country' => ['sometimes', 'nullable', 'string', Rule::in(array_keys(config('countries')))],
            'kill_switch' => ['sometimes', 'boolean'], 'recording_enabled' => ['sometimes', 'boolean'],
            'test_number' => ['nullable', 'string', 'max:32'], 'confirm_test_number' => ['sometimes', 'boolean'],
        ]);
        $settings = CallingSetting::forTeam($request->attributes->get('team')->id);

        if (array_key_exists('test_number', $d)) {
            $number = $d['test_number'] ? PhoneRegions::normalize($d['test_number'], $d['country'] ?? $settings->country) : null;
            if ($d['test_number'] && ! $number) {
                return back()->with('error', 'Enter your phone number in international format.');
            }
            // A new or changed number is only usable once the owner confirms it is their own.
            $changed = $number !== $settings->test_number;
            $settings->test_number = $number;
            if ($number === null || ($changed && ! $request->boolean('confirm_test_number'))) {
                $settings->test_number_confirmed_at = null;
            } elseif ($request->boolean('confirm_test_number')) {
                $settings->test_number_confirmed_at = now();
            }
        }
        $settings->fill(collect($d)->only(['country', 'kill_switch', 'recording_enabled'])->all())->save();

        return back()->with('success', 'Settings saved.');
    }
}

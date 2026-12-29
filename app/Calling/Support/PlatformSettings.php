<?php

namespace App\Calling\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** What the admin can change without touching .env. A saved value replaces the config default. */
class PlatformSettings
{
    /** setting => config key */
    public const KEYS = [
        'price_cents_per_minute' => 'calling.billing.price_cents_per_minute',
        'number_monthly_cents' => 'calling.numbers.monthly_fee_cents',
        'number_markup_percent' => 'calling.numbers.markup_percent',
        'allow_number_purchase' => 'calling.numbers.allow_purchase',
        'calls_paused' => 'calling.kill_switch',
        'shared_numbers' => 'calling.numbers.shared_enabled',
        'own_numbers_for_all' => 'calling.numbers.own_for_all',
        'trial_days' => 'calling.trial.days',
        'trial_minutes' => 'calling.trial.minutes',
        'analysis_monthly_limit' => 'calling.analysis.monthly_limit',
        'chat_monthly_limit' => 'calling.analysis.chat_monthly_limit',
        'ngn_per_usd' => 'calling.payments.per_usd.NGN',
        'main_carrier' => 'calling.numbers.main_carrier',
        'main_voice' => 'calling.default_voice_provider',
        'campaign_max_concurrent' => 'calling.defaults.max_concurrent',
        'campaign_calls_per_minute' => 'calling.defaults.calls_per_minute',
        'campaign_daily_call_limit' => 'calling.defaults.daily_call_limit',
        'campaign_max_attempts' => 'calling.defaults.max_attempts',
        'campaign_retry_interval_minutes' => 'calling.defaults.retry_interval_minutes',
    ];

    private const CACHE = 'calling:platform-settings';

    private const SWITCHES = ['allow_number_purchase', 'calls_paused', 'shared_numbers', 'own_numbers_for_all'];

    private const WORDS = ['main_carrier', 'main_voice'];

    /** The .env value of the emergency stop, kept so that lifting the admin stop returns to it. */
    private static ?bool $envStop = null;

    public static function apply(): void
    {
        self::$envStop ??= (bool) config('calling.kill_switch');
        // Before the first migration there is nothing to read, and the app must still boot.
        $saved = rescue(fn () => Cache::rememberForever(self::CACHE, fn () => DB::table('platform_settings')->pluck('value', 'key')->all()), [], false);

        foreach (self::KEYS as $key => $config) {
            if (! isset($saved[$key])) {
                continue;
            }
            $value = match (true) {
                in_array($key, self::SWITCHES, true) => (bool) $saved[$key],
                in_array($key, self::WORDS, true) => (string) $saved[$key],
                default => (int) $saved[$key],
            };
            // The emergency stop in .env can be added to here, never lifted.
            config([$config => $key === 'calls_paused' ? self::$envStop || $value : $value]);
        }
    }

    /** @param  array<string, int|bool|string>  $values */
    public static function save(array $values): void
    {
        foreach (array_intersect_key($values, self::KEYS) as $key => $value) {
            DB::table('platform_settings')->updateOrInsert(['key' => $key], ['value' => is_string($value) && in_array($key, self::WORDS, true) ? $value : (string) (int) $value]);
        }
        Cache::forget(self::CACHE);
        self::apply();
    }

    /** @return array<string, int|bool|string> */
    public static function current(): array
    {
        return array_map(fn (string $config) => config($config), self::KEYS);
    }
}

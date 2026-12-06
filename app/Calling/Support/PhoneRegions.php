<?php

namespace App\Calling\Support;

/** Country and time zone from an E.164 number. Small on purpose: extend as markets are added. */
class PhoneRegions
{
    /** @var array<string, array{0: string, 1: string}> dial prefix => [country, timezone] (longest prefix wins) */
    private const PREFIXES = [
        '234' => ['NG', 'Africa/Lagos'],
        '233' => ['GH', 'Africa/Accra'],
        '254' => ['KE', 'Africa/Nairobi'],
        '27' => ['ZA', 'Africa/Johannesburg'],
        '44' => ['GB', 'Europe/London'],
        '1' => ['US', 'America/New_York'],
        '91' => ['IN', 'Asia/Kolkata'],
        '971' => ['AE', 'Asia/Dubai'],
    ];

    public static function isE164(?string $number): bool
    {
        return (bool) preg_match('/^\+[1-9]\d{6,14}$/', (string) $number);
    }

    /** Best-effort normalisation. Nigerian local format (080..., 0803...) becomes +234. Returns null when it cannot be trusted. */
    public static function normalize(?string $raw, string $defaultCountry = 'NG'): ?string
    {
        $digits = preg_replace('/[^\d+]/', '', (string) $raw);
        if ($digits === '' || $digits === null) {
            return null;
        }
        if (str_starts_with($digits, '00')) {
            $digits = '+'.substr($digits, 2);
        }
        if (str_starts_with($digits, '+')) {
            return self::isE164($digits) ? $digits : null;
        }
        if ($defaultCountry === 'NG') {
            if (preg_match('/^0([789]\d{9})$/', $digits, $m)) {
                return '+234'.$m[1];
            }
            if (preg_match('/^234([789]\d{9})$/', $digits, $m)) {
                return '+234'.$m[1];
            }
        }

        return null;
    }

    /** @return array{0: string, 1: string}|null */
    private static function lookup(string $e164): ?array
    {
        $digits = ltrim($e164, '+');
        for ($len = 3; $len >= 1; $len--) {
            $prefix = substr($digits, 0, $len);
            if (isset(self::PREFIXES[$prefix])) {
                return self::PREFIXES[$prefix];
            }
        }

        return null;
    }

    public static function country(string $e164): ?string
    {
        return self::lookup($e164)[0] ?? null;
    }

    public static function timezone(string $e164): ?string
    {
        return self::lookup($e164)[1] ?? null;
    }
}

<?php

namespace App\Calling\Support;

/** Country and time zone from an E.164 number, and local-format numbers for any listed country (config/countries.php). */
class PhoneRegions
{
    public static function isE164(?string $number): bool
    {
        return (bool) preg_match('/^\+[1-9]\d{6,14}$/', (string) $number);
    }

    /**
     * International input (+... or 00...) is accepted from anywhere. A local number needs to know
     * which country it belongs to; without one it returns null rather than guessing.
     */
    public static function normalize(?string $raw, ?string $country = null): ?string
    {
        $digits = (string) preg_replace('/[^\d+]/', '', (string) $raw);
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '00')) {
            $digits = '+'.substr($digits, 2);
        }
        if (str_starts_with($digits, '+')) {
            return self::isE164($digits) ? $digits : null;
        }

        $info = $country ? config('countries.'.strtoupper($country)) : null;
        if (! $info) {
            return null;
        }

        // North American numbering: 10 digits, or 11 starting with 1.
        if ($info['dial'][0] === '1') {
            $national = strlen($digits) === 11 && $digits[0] === '1' ? substr($digits, 1) : $digits;

            return strlen($national) === 10 ? '+1'.$national : null;
        }

        $trunk = $info['trunk'];
        if ($trunk !== '' && str_starts_with($digits, $trunk)) {
            $digits = substr($digits, strlen($trunk));
        } elseif (str_starts_with($digits, $info['dial']) && strlen($digits) >= strlen($info['dial']) + 8) {
            $digits = substr($digits, strlen($info['dial'])); // typed with the country code but no "+"
        } elseif ($trunk !== '' && strlen($digits) < 9) {
            return null; // too short to trust without the local "0"
        }

        $e164 = '+'.$info['dial'].$digits;

        return strlen($digits) >= 7 && self::isE164($e164) ? $e164 : null;
    }

    public static function country(string $e164): ?string
    {
        $digits = ltrim($e164, '+');
        $best = null;
        $length = 0;
        foreach ((array) config('countries') as $code => $info) {
            // First listed wins a tie (+1 is the US unless a longer prefix matches).
            if (strlen($info['dial']) > $length && str_starts_with($digits, $info['dial'])) {
                $best = $code;
                $length = strlen($info['dial']);
            }
        }

        return $best;
    }

    public static function timezone(string $e164): ?string
    {
        $country = self::country($e164);

        return $country ? config("countries.{$country}.tz") : null;
    }
}

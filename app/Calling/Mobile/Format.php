<?php

namespace App\Calling\Mobile;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Http\Request;

/** The formats the phone app reads: moments, money and lists. */
class Format
{
    /** Credit is kept in US cents, so that is the currency sent. */
    public const CURRENCY = 'USD';

    public static function moment(?CarbonInterface $at): ?string
    {
        return $at?->copy()->utc()->format('Y-m-d\TH:i:s\Z');
    }

    /** @return array{amount: int, currency: string} */
    public static function money(int $cents): array
    {
        return ['amount' => $cents, 'currency' => self::CURRENCY];
    }

    public static function limit(Request $request): int
    {
        return max(1, min(100, $request->integer('limit', 30)));
    }

    /**
     * @param  callable(mixed): array<string, mixed>  $present
     * @return array{items: list<array<string, mixed>>, nextCursor: string|null}
     */
    public static function page(CursorPaginator $page, callable $present): array
    {
        return ['items' => array_values(array_map($present, $page->items())), 'nextCursor' => $page->nextCursor()?->encode()];
    }

    public static function search(Request $request): string
    {
        $value = $request->query('search');

        return is_string($value) ? mb_substr(trim($value), 0, 80) : '';
    }

    /** "%word%", with the person's own % and _ taken literally. */
    public static function like(string $search): string
    {
        return '%'.addcslashes($search, '%_\\').'%';
    }

    /** The digits of a search for a phone number, or null when there are fewer than three. A leading 0 is dropped, as numbers are kept with the country code. */
    public static function digits(string $search): ?string
    {
        if (preg_match('/[\p{L}]/u', $search)) {
            return null;
        }
        $digits = ltrim((string) preg_replace('/\D/', '', $search), '0');

        return strlen($digits) >= 3 ? $digits : null;
    }

    /** @param  array<string, int|float>  $parts  @return array<string, int> whole percentages that add up to 100, or all zero */
    public static function percentages(array $parts): array
    {
        $sum = array_sum($parts);
        if ($sum <= 0) {
            return array_map(fn () => 0, $parts);
        }
        $exact = array_map(fn ($part) => $part * 100 / $sum, $parts);
        $whole = array_map(fn ($part) => (int) floor($part), $exact);
        $left = array_map(fn ($part) => $part - floor($part), $exact);
        arsort($left);
        foreach (array_slice(array_keys($left), 0, 100 - array_sum($whole)) as $key) {
            $whole[$key]++;
        }

        return $whole;
    }
}

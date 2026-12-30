<?php

namespace App\Calling\Admin;

use App\Calling\Campaigns\CampaignLimits;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * How the app works, written for the administrator. The chapters are the Markdown files in docs/guide, so the page and
 * the project never say different things, and figures such as prices are filled in from the settings in use.
 */
class Guide
{
    public function __construct(private readonly CampaignLimits $limits) {}

    /** @return list<array{id: string, title: string, html: string, text: string}> */
    public function chapters(): array
    {
        $figures = $this->figures();

        return collect(File::glob(base_path('docs/guide/*.md')))->sort()->values()->map(function (string $path) use ($figures) {
            $markdown = strtr(File::get($path), $figures);
            $title = trim((string) Str::of($markdown)->after('# ')->before("\n"));
            $body = trim((string) Str::of($markdown)->after("\n"));
            $html = Str::markdown($body, ['html_input' => 'strip', 'allow_unsafe_links' => false]);

            return [
                'id' => (string) Str::of(basename($path, '.md'))->after('-'),
                'title' => $title,
                'html' => $this->drawFlows($html),
                'text' => Str::lower($title.' '.html_entity_decode(strip_tags($html))),
            ];
        })->all();
    }

    /** A ```flow block, "A -> B -> C", becomes a row of steps. */
    private function drawFlows(string $html): string
    {
        return (string) preg_replace_callback('/<pre><code class="language-flow">(.*?)<\/code><\/pre>/s', function (array $match) {
            $steps = array_map('trim', explode('-&gt;', trim($match[1])));

            return '<ol class="flow">'.implode('', array_map(fn (string $step) => "<li>{$step}</li>", $steps)).'</ol>';
        }, $html);
    }

    /** @return array<string, string> */
    private function figures(): array
    {
        $money = fn (int $cents) => '$'.number_format($cents / 100, 2);
        $values = [
            'price' => $money((int) config('calling.billing.price_cents_per_minute')),
            'number_fee' => $money((int) config('calling.numbers.monthly_fee_cents')),
            'ngn' => number_format((float) config('calling.payments.per_usd.NGN')),
            'trial_days' => config('calling.trial.days'),
            'trial_minutes' => config('calling.trial.minutes') ?: 'unlimited',
            'test_calls' => config('calling.test_calls_per_hour'),
            'csv_rows' => number_format((int) config('calling.limits.csv_max_rows')),
            'max_concurrent' => config('calling.defaults.max_concurrent'),
            'calls_per_minute' => config('calling.defaults.calls_per_minute'),
            'daily_limit' => config('calling.defaults.daily_call_limit'),
            'max_attempts' => config('calling.defaults.max_attempts'),
            'same_person_gap' => config('calling.limits.same_person_gap_minutes'),
            'retry_minutes' => config('calling.defaults.retry_interval_minutes'),
            'ceiling_concurrent' => $this->limits->hardCeiling('max_concurrent'),
            'ceiling_per_minute' => $this->limits->hardCeiling('calls_per_minute'),
            'callback_days' => config('calling.inbound.callback_window_days'),
            'app_url' => rtrim((string) config('app.url'), '/'),
            'webhook_url' => rtrim((string) (config('calling.webhook_base_url') ?: config('app.url')), '/'),
        ];

        return collect($values)->mapWithKeys(fn ($value, string $key) => ["{{{$key}}}" => (string) $value])->all();
    }
}

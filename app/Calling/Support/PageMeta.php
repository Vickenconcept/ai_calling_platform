<?php

namespace App\Calling\Support;

use App\Calling\Billing\Plans;
use App\Models\Plan;
use Illuminate\Http\Request;
use RalphJSmit\Laravel\SEO\SchemaCollection;
use RalphJSmit\Laravel\SEO\Support\ImageMeta;
use RalphJSmit\Laravel\SEO\Support\SEOData;

/**
 * What search engines and link previews are told about a page. It is written by the server, because
 * they do not run the app's JavaScript.
 */
class PageMeta
{
    /** Shown when a link is shared: 1200 x 630, in public/. */
    private const SHARE_IMAGE = '/images/og.png';

    /**
     * The pages anyone may find, by route name. Everything else is private and kept out of search.
     *
     * @var array<string, array{title: string, description: string}>
     */
    public const PUBLIC_PAGES = [
        'home' => [
            'title' => 'AI agents that make your calls',
            'description' => 'An AI that phones your customers for you: reminders, follow-ups and surveys, with a clear record of what every person said.',
        ],
        'register' => [
            'title' => 'Create your account',
            'description' => 'Set up an AI calling agent for your business, hear it on your own phone, then let it call your list.',
        ],
        'login' => [
            'title' => 'Log in',
            'description' => 'Log in to see your calls, appointments and campaigns.',
        ],
        'terms' => [
            'title' => 'Terms of use',
            'description' => 'The terms for using our AI calling service, including what you must do before calling anyone.',
        ],
        'privacy' => [
            'title' => 'Privacy policy',
            'description' => 'What we collect, why we keep it, and your choices about your data and your calls.',
        ],
        'calling-rules' => [
            'title' => 'Calling rules',
            'description' => 'What you must do before and during calls: consent, calling hours, honesty and stopping when asked.',
        ],
        'delete-request' => [
            'title' => 'Delete your account',
            'description' => 'How to delete your account and data, in the phone app or without it, and what is deleted.',
        ],
    ];

    public static function for(Request $request): SEOData
    {
        $route = $request->route()?->getName();
        $page = self::PUBLIC_PAGES[$route] ?? null;

        if (! $page) {
            return new SEOData(title: (string) config('app.name'), image: asset(self::SHARE_IMAGE), imageMeta: new ImageMeta(self::SHARE_IMAGE), enableTitleSuffix: false, robots: 'noindex, nofollow');
        }

        return new SEOData(
            title: $page['title'],
            description: $page['description'],
            // A full address keeps the scheme the site is served on; the package would force https.
            image: asset(self::SHARE_IMAGE),
            imageMeta: new ImageMeta(self::SHARE_IMAGE),
            schema: $route === 'home' ? self::homeSchema($page['description']) : null,
        );
    }

    /** Structured data for the landing page: who we are and what the service costs. */
    private static function homeSchema(string $description): SchemaCollection
    {
        $name = (string) config('app.name');
        $home = url('/');
        $money = fn (int $cents): string => number_format($cents / 100, 2, '.', '');
        $offer = fn (string $price, string $unit): array => [
            '@type' => 'Offer',
            'priceSpecification' => ['@type' => 'UnitPriceSpecification', 'price' => $price, 'priceCurrency' => 'USD', 'unitText' => $unit],
        ];
        $plans = app(Plans::class)->onOffer();
        $offers = $plans->isEmpty()
            ? $offer($money((int) config('calling.billing.price_cents_per_minute')), 'minute of calling')
            : $plans->map(fn (Plan $plan): array => ['name' => $plan->name] + $offer($money($plan->price_cents), 'month'))->all();

        return SchemaCollection::make()
            ->add(fn (): array => [
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                'name' => config('calling.company.name') ?: $name,
                'url' => $home,
                'logo' => url('/apple-touch-icon.png'),
                ...(config('calling.company.email') ? ['email' => config('calling.company.email')] : []),
            ])
            ->add(fn (): array => [
                '@context' => 'https://schema.org',
                '@type' => 'SoftwareApplication',
                'name' => $name,
                'url' => $home,
                'description' => $description,
                'applicationCategory' => 'BusinessApplication',
                'operatingSystem' => 'Web',
                'offers' => $offers,
            ]);
    }
}

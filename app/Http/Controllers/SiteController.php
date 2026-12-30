<?php

namespace App\Http\Controllers;

use App\Calling\Billing\Plans;
use App\Calling\Payments\Payments;
use App\Calling\Support\PageMeta;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The pages anyone can see without an account. */
class SiteController extends Controller
{
    public function home(Payments $payments, Plans $plans): Response
    {
        return Inertia::render('Welcome', [
            'trial' => ['days' => (int) config('calling.trial.days'), 'minutes' => (int) config('calling.trial.minutes')],
            'pricePerMinuteCents' => (int) config('calling.billing.price_cents_per_minute'),
            'plans' => $plans->onOffer()->map($plans->present(...))->values(),
            'payWith' => array_column($payments->available(), 'label'),
            'supportEmail' => config('calling.company.email'),
            'industries' => array_values(array_column(array_diff_key(config('industries'), ['general' => true]), 'label')),
        ]);
    }

    public function sitemap(): HttpResponse
    {
        $urls = collect(array_keys(PageMeta::PUBLIC_PAGES))
            ->map(fn (string $route): string => '  <url><loc>'.e(route($route)).'</loc></url>')
            ->implode("\n");

        return response('<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n".$urls."\n".'</urlset>'."\n")
            ->header('Content-Type', 'application/xml');
    }

    public function robots(): HttpResponse
    {
        return response("User-agent: *\nDisallow: /admin\nDisallow: /webhooks\n\nSitemap: ".url('/sitemap.xml')."\n")
            ->header('Content-Type', 'text/plain');
    }

    public function privacy(): Response
    {
        return $this->legal('legal/Privacy');
    }

    public function terms(): Response
    {
        return $this->legal('legal/Terms');
    }

    private function legal(string $page): Response
    {
        return Inertia::render($page, [
            'company' => config('calling.company.name') ?: config('app.name'),
            'email' => config('calling.company.email'),
        ]);
    }
}

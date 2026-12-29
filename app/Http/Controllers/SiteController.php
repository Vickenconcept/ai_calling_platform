<?php

namespace App\Http\Controllers;

use App\Calling\Payments\Payments;
use Inertia\Inertia;
use Inertia\Response;

/** The pages anyone can see without an account. */
class SiteController extends Controller
{
    public function home(Payments $payments): Response
    {
        return Inertia::render('Welcome', [
            'trial' => ['days' => (int) config('calling.trial.days'), 'minutes' => (int) config('calling.trial.minutes')],
            'pricePerMinuteCents' => (int) config('calling.billing.price_cents_per_minute'),
            'payWith' => array_column($payments->available(), 'label'),
            'supportEmail' => config('calling.company.email'),
            'industries' => array_values(array_column(array_diff_key(config('industries'), ['general' => true]), 'label')),
        ]);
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

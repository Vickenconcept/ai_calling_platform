<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SitePagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitors_see_the_current_price_and_the_legal_pages(): void
    {
        config(['calling.billing.price_cents_per_minute' => 22, 'calling.company.name' => 'Acme Ltd']);

        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->component('Welcome')->where('pricePerMinuteCents', 22));
        $this->get('/privacy')->assertInertia(fn (AssertableInertia $page) => $page->component('legal/Privacy')->where('company', 'Acme Ltd'));
        $this->get('/terms')->assertInertia(fn (AssertableInertia $page) => $page->component('legal/Terms'));
    }
}

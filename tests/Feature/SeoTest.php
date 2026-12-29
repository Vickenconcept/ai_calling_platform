<?php

namespace Tests\Feature;

use App\Calling\Support\PageMeta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_public_page_is_described_for_search_and_sharing(): void
    {
        config(['app.name' => 'Acme Calls']);

        foreach (PageMeta::PUBLIC_PAGES as $route => $page) {
            $this->get(route($route))
                ->assertOk()
                ->assertSee('<title data-inertia>'.$page['title'], false)
                ->assertSee('<meta name="description" content="'.e($page['description']).'">', false)
                ->assertSee('<meta property="og:image" content="'.asset('images/og.png').'">', false)
                ->assertSee('<meta property="og:image:width" content="1200">', false)
                ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
                ->assertSee('<link rel="canonical" href="'.route($route).'">', false)
                ->assertDontSee('noindex');
        }

        $this->assertFileExists(public_path('images/og.png'));
    }

    public function test_the_landing_page_carries_structured_data_with_the_price(): void
    {
        config(['calling.billing.price_cents_per_minute' => 15]);

        $this->get(route('home'))
            ->assertSee('application/ld+json', false)
            ->assertSee('"SoftwareApplication"', false)
            ->assertSee('"price":"0.15"', false);
    }

    public function test_signed_in_pages_are_kept_out_of_search(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }

    public function test_crawlers_are_given_a_sitemap_of_the_public_pages(): void
    {
        $this->get('/robots.txt')
            ->assertOk()
            ->assertSee('Sitemap: '.url('/sitemap.xml'), false);

        $response = $this->get('/sitemap.xml')->assertOk();

        foreach (array_keys(PageMeta::PUBLIC_PAGES) as $route) {
            $response->assertSee('<loc>'.route($route).'</loc>', false);
        }
    }
}

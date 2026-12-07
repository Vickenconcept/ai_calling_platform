<?php

namespace Tests\Feature\Calling;

use App\Calling\Support\PhoneRegions;
use App\Models\CallingSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class CountryTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
    }

    #[DataProvider('numbers')]
    public function test_local_numbers_are_read_using_the_country(string $raw, ?string $country, ?string $expected): void
    {
        $this->assertSame($expected, PhoneRegions::normalize($raw, $country));
    }

    public static function numbers(): array
    {
        return [
            'Nigeria' => ['0803 123 4567', 'NG', '+2348031234567'],
            'United Kingdom' => ['07700 900123', 'GB', '+447700900123'],
            'United States' => ['(415) 555-0123', 'US', '+14155550123'],
            'India' => ['098765 43210', 'IN', '+919876543210'],
            'international needs no country' => ['+49 30 1234567', null, '+49301234567'],
            'another country than home' => ['+254712345678', 'NG', '+254712345678'],
            'local without a country' => ['08031234567', null, null],
        ];
    }

    public function test_the_workspace_country_is_optional_and_validated(): void
    {
        [$user, $team] = $this->tenant();
        $url = "/{$team->slug}/calling/settings";
        $this->assertNull(CallingSetting::forTeam($team->id)->country);

        $this->actingAs($user)->put($url, ['country' => 'KE'])->assertSessionHas('success');
        $this->assertSame('KE', CallingSetting::forTeam($team->id)->country);

        $this->actingAs($user)->put($url, ['country' => 'ZZ'])->assertSessionHasErrors('country');
        $this->assertSame('KE', CallingSetting::forTeam($team->id)->country);
    }

    public function test_every_voice_is_offered_whatever_the_workspace_country(): void
    {
        [$user, $team] = $this->tenant();
        $this->actingAs($user)->put("/{$team->slug}/calling/settings", ['country' => 'NG']);
        $total = count(config('voice_profiles.profiles'));

        $this->actingAs($user)->get("/{$team->slug}/calling/agents")
            ->assertInertia(fn ($page) => $page->has('voiceProfiles', $total)->where('region.country', 'NG'));
    }

    public function test_every_voice_belongs_to_a_known_country_or_is_international(): void
    {
        foreach (config('voice_profiles.profiles') as $profile) {
            $this->assertContains($profile['region'], [...array_keys(config('countries')), 'INT'], $profile['id']);
        }
    }
}

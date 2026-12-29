<?php

namespace Tests\Feature\Calling;

use App\Calling\Data\NumberSearchCriteria;
use App\Calling\Numbers\NumberRouting;
use App\Calling\Registry\ProviderRegistry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SignalWireTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.admin_email' => 'boss@example.com',
            'calling.default_telephony_provider' => 'zernio',
            'calling.providers.telephony.signalwire.credentials' => ['project_id' => 'p', 'api_token' => 't', 'sip_username' => 'retell', 'sip_password' => 's'],
            'calling.providers.telephony.signalwire.options' => ['space' => 'x.signalwire.com', 'sip_domain' => 'ai.dapp.signalwire.com', 'inbound_resource_id' => 'res-1', 'monthly_cents' => 50],
        ]);
    }

    public function test_the_admin_switches_where_new_numbers_come_from(): void
    {
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        $routing = app(NumberRouting::class);
        $this->assertSame(['zernio'], $routing->carriersFor('US'));

        $this->actingAs($admin)->put(route('admin.services.carrier'), ['carrier' => 'signalwire'])->assertSessionHasNoErrors();

        $this->assertSame(['signalwire'], $routing->carriersFor('US'));
        $this->assertSame(['signalwire'], $routing->map()['countries']['US']);
        foreach (['CA', 'GB', 'AU', 'IE', 'NZ'] as $country) {
            $this->assertSame(['signalwire'], $routing->carriersFor($country), $country);
        }
        $this->assertSame(['zernio'], $routing->carriersFor('DE'));
        $this->assertSame(['africastalking'], $routing->carriersFor('NG'));
    }

    public function test_a_carrier_without_keys_cannot_be_chosen(): void
    {
        config(['calling.providers.telephony.signalwire.options' => []]);
        $admin = User::factory()->create(['email' => 'boss@example.com']);

        $this->actingAs($admin)->put(route('admin.services.carrier'), ['carrier' => 'signalwire'])->assertSessionHasErrors('carrier');

        $this->assertSame(['zernio'], app(NumberRouting::class)->carriersFor('US'));
    }

    public function test_numbers_can_be_bought_before_calling_is_set_up_and_wait_for_it(): void
    {
        config(['calling.providers.telephony.signalwire.options' => ['space' => 'x.signalwire.com'], 'calling.providers.telephony.signalwire.credentials.sip_password' => null]);
        $carrier = app(ProviderRegistry::class)->telephony('signalwire');

        $this->assertTrue($carrier->configured());
        $this->assertNull($carrier->sipTrunk('num-1'));
    }

    public function test_it_searches_and_connects_a_number_even_when_incoming_routing_fails(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            '*/laml/2010-04-01/Accounts/p/AvailablePhoneNumbers/GB/Local*' => Http::response(['available_phone_numbers' => [['phone_number' => '+442079460000']]]),
            '*/fabric/resources/res-1/phone_routes' => Http::response(['error' => 'no'], 422),
        ]);
        $carrier = app(ProviderRegistry::class)->telephony('signalwire');

        $found = $carrier->searchNumbers(new NumberSearchCriteria('GB'))[0];
        $this->assertSame(['+442079460000', 'GB', 50], [$found->e164, $found->country, $found->monthlyCostCents]);
        $trunk = $carrier->sipTrunk('num-1');

        $this->assertSame(['ai.dapp.signalwire.com', 'TLS'], [$trunk->terminationUri, $trunk->transport]);
        Http::assertSent(fn (Request $r) => ($r['phone_route_id'] ?? null) === 'num-1');
        $this->assertDatabaseHas('system_failures', ['part' => 'SignalWire']);
    }
}

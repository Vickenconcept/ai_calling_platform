<?php

namespace Tests\Feature\Calling;

use App\Calling\Compliance\ComplianceGate;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Numbers\NumberRouting;
use App\Calling\Providers\Fake\FakeTelephonyProvider;
use App\Calling\Providers\Fake\FakeVoiceAgentProvider;
use App\Enums\TeamRole;
use App\Models\PhoneNumber;
use App\Models\Team;
use App\Models\UsageEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class NumberProvisioningTest extends TestCase
{
    use CreatesTenants {
        tenant as createTenant;
    }
    use RefreshDatabase;

    /** @return array{0: User, 1: Team} A workspace the admin has let buy its own numbers. */
    protected function tenant(): array
    {
        [$user, $team] = $this->createTenant();
        $team->forceFill(['own_numbers_enabled' => true])->save();

        return [$user, $team];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        config([
            'calling.default_voice_provider' => 'fake',
            'calling.default_telephony_provider' => 'fake',
        ]);
        Http::preventStrayRequests();
    }

    public function test_nigerian_numbers_are_never_routed_to_zernio(): void
    {
        config(['calling.default_telephony_provider' => 'zernio']);
        $routing = app(NumberRouting::class);

        $this->assertSame(['pressone'], $routing->carriersFor('NG'));
        $this->assertSame(['zernio'], $routing->carriersFor('US'));
    }

    public function test_a_nigerian_number_is_bought_from_signals_and_imported_into_retell(): void
    {
        config([
            'calling.default_voice_provider' => 'retell',
            'calling.providers.voice_agent.retell.credentials.api_key' => 'r',
            'calling.providers.telephony.pressone.credentials.api_key' => 'p',
            'calling.providers.telephony.pressone.options.ngn_per_usd' => 1500,
        ]);
        $block = ['id' => 'blk-1', 'start' => '2013301234', 'end' => '2013301234', 'status' => 'active', 'revision' => 3, 'routes' => []];
        Http::fake([
            'api.signals.pressone.africa/numbers/blocks/search*' => Http::response(['data' => [['start' => '2013301234', 'end' => '2013301234', 'monthly_minor' => 1500000, 'setup_minor' => 0]]]),
            'api.signals.pressone.africa/numbers/blocks/holds' => Http::response(['block_id' => 'blk-1', 'quote' => ['id' => 'q-1']], 201),
            'api.signals.pressone.africa/numbers/quotes/q-1' => Http::response(['quote_hash' => 'hash-1']),
            'api.signals.pressone.africa/numbers/blocks/blk-1/assign' => Http::response(['state' => 'active'], 202),
            'api.signals.pressone.africa/numbers/blocks/blk-1/routes' => Http::response(['data' => []]),
            'api.signals.pressone.africa/numbers/blocks/blk-1' => Http::response($block),
            'api.signals.pressone.africa/outbound-policies' => Http::response(['data' => [['id' => 'pol-1', 'name' => 'ai-calling', 'status' => 'active']]]),
            'api.signals.pressone.africa/trunks' => Http::response(['trunk' => ['id' => 'trk-1'], 'digest_password' => null], 201),
            'api.signals.pressone.africa/trunks/trk-1' => Http::response(['id' => 'trk-1', 'revision' => 1]),
            'api.signals.pressone.africa/trunks/trk-1/digest-credentials' => Http::response(['username' => 'sig_u', 'password' => 'secret'], 201),
            'api.retellai.com/import-phone-number' => Http::response([]),
        ]);
        [$user, $team] = $this->tenant();
        $this->grantCredit($team);

        $this->actingAs($user)->post($this->url($team, 'search'), ['country' => 'NG', 'telephony_provider' => 'pressone']);
        $this->actingAs($user)->post($this->url($team, 'purchase'), ['e164' => '+2342013301234', 'telephony_provider' => 'pressone', 'confirm_purchase' => true]);

        $number = PhoneNumber::withoutGlobalScopes()->sole();
        $this->assertSame(['active', 'trk-1', 'blk-1', 1000], [$number->status, $number->sip_reference, $number->provider_number_id, $number->monthly_cost_cents]);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/assign') && $r['quote_hash'] === 'hash-1' && $r->hasHeader('Signals-Version'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/routes') && $r['slices'][0]['target']['id'] === 'trk-1' && $r->header('If-Match') === ['"3"']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/import-phone-number')
            && $r['termination_uri'] === 'sip.trunk.pressone.co' && $r['sip_trunk_auth_username'] === 'sig_u' && $r['sip_trunk_auth_password'] === 'secret');
    }

    public function test_a_number_that_cannot_reach_nigeria_is_not_used_to_call_it(): void
    {
        [, $team] = $this->tenant();
        $number = $this->number($team, ['e164' => '+14155550100', 'telephony_provider' => 'zernio']);
        $campaign = $this->campaign($team, $this->agent($team), $number);
        $contact = $this->contact($team);

        $decision = app(ComplianceGate::class)->check($campaign, $this->enroll($campaign, $contact), $contact);

        $this->assertSame('number_cannot_reach_country', $decision->reason);
    }

    public function test_a_provider_cannot_be_used_for_a_country_it_is_not_routed_to(): void
    {
        config(['calling.providers.telephony.zernio.credentials.api_key' => 'z']);
        [$user, $team] = $this->tenant();

        $this->actingAs($user)->post($this->url($team, 'search'), ['country' => 'NG', 'telephony_provider' => 'zernio'])
            ->assertSessionHas('error');

        Http::assertNothingSent();
    }

    public function test_a_searched_number_is_bought_charged_and_connected(): void
    {
        config(['calling.numbers.monthly_fee_cents' => 0]); // No minimum price: the carrier's own is charged.
        [$user, $team] = $this->tenant();
        $this->grantCredit($team, 1000);
        $e164 = $this->search($user, $team);

        $this->actingAs($user)->post($this->url($team, 'purchase'), $this->order($e164))->assertSessionHas('success');

        $number = PhoneNumber::withoutGlobalScopes()->sole();
        $this->assertSame(['active', 'fake', 'managed'], [$number->status, $number->voice_provider, $number->source]);
        $this->assertSame(-150, (int) UsageEntry::withoutGlobalScopes()->where('type', 'number_rental')->sum('amount_cents'));
    }

    public function test_nothing_is_bought_without_a_search_or_without_credit(): void
    {
        [$user, $team] = $this->tenant();

        $this->actingAs($user)->post($this->url($team, 'purchase'), $this->order('+2348000000001'))->assertSessionHas('error');
        $e164 = $this->search($user, $team);
        $this->actingAs($user)->post($this->url($team, 'purchase'), $this->order($e164))->assertSessionHas('error');

        $this->assertSame([], FakeTelephonyProvider::$bought);
        $this->assertSame(0, PhoneNumber::withoutGlobalScopes()->count());
    }

    public function test_a_voice_provider_outage_keeps_the_paid_number_and_a_retry_connects_it(): void
    {
        [$user, $team] = $this->tenant();
        $this->grantCredit($team);
        $e164 = $this->search($user, $team);
        $voice = config('calling.default_voice_provider');
        config(['calling.default_voice_provider' => 'retell', 'calling.providers.voice_agent.retell.credentials.api_key' => 'r']);
        Http::fake(['api.retellai.com/*' => Http::response('down', 503)]);

        $this->actingAs($user)->post($this->url($team, 'purchase'), $this->order($e164))->assertSessionHas('success');

        $number = PhoneNumber::withoutGlobalScopes()->sole();
        $this->assertSame('error', $number->status);

        config(['calling.default_voice_provider' => $voice]);
        $this->actingAs($user)->post($this->url($team, "{$number->id}/connect"));

        $this->assertSame('active', $number->refresh()->status);
        $this->assertSame([$e164], FakeTelephonyProvider::$bought);
    }

    public function test_a_refused_order_leaves_no_number_and_no_charge(): void
    {
        [$user, $team] = $this->tenant();
        $this->grantCredit($team);
        $e164 = $this->search($user, $team);
        FakeTelephonyProvider::$failWith = new ProviderException('sold out', false, 409);

        $this->actingAs($user)->post($this->url($team, 'purchase'), $this->order($e164))->assertSessionHas('error');

        $this->assertSame(0, PhoneNumber::withoutGlobalScopes()->count());
        $this->assertSame(0, UsageEntry::withoutGlobalScopes()->where('type', 'number_rental')->count());
    }

    public function test_removing_a_bought_number_releases_it_at_the_carrier(): void
    {
        [$user, $team] = $this->tenant();
        $number = $this->number($team, ['provider_number_id' => 'n1', 'voice_provider' => 'fake']);

        $this->actingAs($user)->delete($this->url($team, (string) $number->id))->assertSessionHas('success');

        $this->assertSame(['n1'], FakeTelephonyProvider::$released);
        $this->assertModelMissing($number);
    }

    public function test_a_plain_member_cannot_spend_money_or_remove_numbers(): void
    {
        [, $team] = $this->tenant();
        $number = $this->number($team);
        $member = User::factory()->create();
        $team->members()->attach($member, ['role' => TeamRole::Member->value]);

        $this->actingAs($member)->post($this->url($team, 'purchase'), $this->order('+2348000000001'))->assertForbidden();
        $this->actingAs($member)->delete($this->url($team, (string) $number->id))->assertForbidden();

        $this->assertModelExists($number);
    }

    public function test_a_zernio_number_is_bought_trunked_and_imported_into_retell(): void
    {
        config([
            'calling.default_voice_provider' => 'retell',
            'calling.providers.voice_agent.retell.credentials.api_key' => 'r',
            'calling.providers.telephony.zernio.credentials.api_key' => 'z',
            'calling.providers.telephony.zernio.options.profile_id' => 'profile-1',
        ]);
        Http::fake([
            'zernio.com/api/v1/phone-numbers/countries' => Http::response(['countries' => []]),
            'zernio.com/api/v1/phone-numbers/available*' => Http::response(['numbers' => [['phoneNumber' => '+14155550100']]]),
            'zernio.com/api/v1/phone-numbers/purchase' => Http::response(['numberId' => 'num-1']),
            'zernio.com/api/v1/phone-numbers/num-1/voice' => Http::response([]),
            'zernio.com/api/v1/phone-numbers/sip-trunks' => Http::response(['id' => 'trunk-1', 'termination' => ['uri' => 'sip.carrier.test', 'username' => 'u'], 'digestPassword' => 'p']),
            'zernio.com/api/v1/phone-numbers/num-1/sip-trunk' => Http::response([]),
            'api.retellai.com/import-phone-number' => Http::response([]),
        ]);
        [$user, $team] = $this->tenant();
        $this->grantCredit($team);

        $this->actingAs($user)->post($this->url($team, 'search'), ['country' => 'US', 'telephony_provider' => 'zernio']);
        $this->actingAs($user)->post($this->url($team, 'purchase'), ['e164' => '+14155550100', 'telephony_provider' => 'zernio', 'confirm_purchase' => true]);

        $number = PhoneNumber::withoutGlobalScopes()->sole();
        $this->assertSame(['active', 'trunk-1', 'retell'], [$number->status, $number->sip_reference, $number->voice_provider]);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/import-phone-number')
            && $r['termination_uri'] === 'sip.carrier.test' && $r['sip_trunk_auth_password'] === 'p');
        $this->assertSame([], FakeVoiceAgentProvider::$calls);
    }

    private function search(User $user, Team $team): string
    {
        $this->actingAs($user)->post($this->url($team, 'search'), ['country' => 'NG', 'telephony_provider' => 'fake']);

        return session('number_search')['offers'][0]['e164'];
    }

    /** @return array<string, mixed> */
    private function order(string $e164): array
    {
        return ['e164' => $e164, 'telephony_provider' => 'fake', 'confirm_purchase' => true];
    }

    private function url(Team $team, string $path): string
    {
        return "/{$team->slug}/calling/numbers/{$path}";
    }
}

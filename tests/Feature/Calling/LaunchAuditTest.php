<?php

namespace Tests\Feature\Calling;

use App\Calling\Billing\Credits;
use App\Calling\Billing\RecordCallUsage;
use App\Calling\Billing\Trial;
use App\Calling\Calls\CallPlacer;
use App\Calling\Calls\PromptBuilder;
use App\Calling\Calls\TestCallService;
use App\Calling\Campaigns\ContactImporter;
use App\Calling\Exceptions\TestCallRefused;
use App\Calling\Inbound\InboundRouter;
use App\Calling\Numbers\AnsweringGuard;
use App\Calling\Providers\Fake\FakeVoiceAgentProvider;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Suppression;
use App\Models\UsageEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

/** Gaps found before launch, each one a way to lose money, data or a customer. */
class LaunchAuditTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        Queue::fake();
        config(['inertia.ssr.enabled' => false, 'app.admin_email' => 'boss@example.com', 'calling.default_voice_provider' => 'fake']);
    }

    private function madeCall($team, array $attrs = []): Call
    {
        static $n = 0;

        return Call::withoutGlobalScopes()->create($attrs + ['team_id' => $team->id, 'to_number' => '+2348022222222', 'from_number' => '+2348011112222', 'idempotency_key' => 'c'.++$n, 'status' => 'completed', 'duration_seconds' => 61]);
    }

    public function test_test_calls_need_credit_and_are_charged_after_the_trial(): void
    {
        [, $team] = $this->tenant(); // never had a trial, like a second workspace
        $agent = $this->agent($team);
        $this->number($team);
        CallingSetting::forTeam($team->id)->forceFill(['test_number' => '+2348022222222', 'test_number_confirmed_at' => now()])->save();

        try {
            app(TestCallService::class)->start($team->id, $agent);
            $this->fail('A test call was placed without credit.');
        } catch (TestCallRefused) {
        }

        $this->grantCredit($team, 100);
        app(TestCallService::class)->start($team->id, $agent);
        app(RecordCallUsage::class)->handle(['call_id' => $this->madeCall($team, ['is_test' => true])->id], $team->id);

        $this->assertSame(70, app(Credits::class)->balanceCents($team->id));
    }

    public function test_the_platforms_own_workspace_calls_without_credit_but_a_customer_who_invited_the_admin_does_not(): void
    {
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        [, $customer] = $this->tenant();
        $customer->members()->attach($admin, ['role' => 'admin']);
        $credits = app(Credits::class);

        app(RecordCallUsage::class)->handle(['call_id' => $this->madeCall($admin->currentTeam)->id], $admin->currentTeam->id);

        $this->assertTrue($credits->coversAnotherCall($admin->currentTeam->id));
        $this->assertSame(0, $credits->balanceCents($admin->currentTeam->id));
        $this->assertFalse($credits->coversAnotherCall($customer->id));
    }

    public function test_a_call_is_given_no_more_time_than_is_left_to_pay_for(): void
    {
        [, $team] = $this->tenant();
        $credits = app(Credits::class);
        $this->grantCredit($team, 60); // four minutes at 15 cents
        $this->assertSame(240, $credits->affordableSeconds($team->id));

        $this->madeCall($team, ['status' => 'in_progress']);
        $this->assertSame(120, $credits->affordableSeconds($team->id));

        $call = $this->madeCall($team, ['status' => 'queued', 'is_test' => true, 'agent_id' => $this->agent($team)->id, 'duration_seconds' => null]);
        app(CallPlacer::class)->place($call);
        $this->assertSame(120, FakeVoiceAgentProvider::$calls[array_key_last(FakeVoiceAgentProvider::$calls)]->maxCallSeconds);
    }

    public function test_a_person_gets_one_free_trial(): void
    {
        $this->assertSame(Trial::fingerprint('Ada.Obi+two@gmail.com'), Trial::fingerprint('adaobi@googlemail.com'));
        $this->assertNotSame(Trial::fingerprint('a.b@company.com'), Trial::fingerprint('ab@company.com'));

        $join = fn (string $email) => $this->post('/register', ['name' => 'Ada', 'email' => $email, 'password' => 'Str0ng-pass-word!', 'password_confirmation' => 'Str0ng-pass-word!']);
        $join('ada@gmail.com')->assertSessionHasNoErrors();
        $first = User::query()->where('email', 'ada@gmail.com')->sole();
        $this->assertNotNull($first->currentTeam->trial_ends_at);
        $first->delete();
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $join('ada+again@gmail.com')->assertSessionHasNoErrors();
        $this->assertNull(User::query()->where('email', 'ada+again@gmail.com')->sole()->currentTeam->trial_ends_at);
    }

    public function test_a_number_stops_being_answered_without_credit_and_starts_again_with_it(): void
    {
        [, $team] = $this->tenant();
        $agent = $this->agent($team);
        $number = $this->number($team, ['voice_provider' => 'fake', 'inbound_agent_id' => $agent->id]);
        FakeVoiceAgentProvider::$inbound[$number->e164] = 'fake-agent-1';

        app(AnsweringGuard::class)->sync();
        $this->assertNull(FakeVoiceAgentProvider::$inbound[$number->e164] ?? null);
        $this->assertNull(app(InboundRouter::class)->route($number->e164, '+2348022222222'));

        $this->grantCredit($team);
        app(AnsweringGuard::class)->sync();
        $this->assertSame('fake-agent-1', FakeVoiceAgentProvider::$inbound[$number->e164]);
        $this->assertSame($agent->id, $number->refresh()->inbound_agent_id);
        $this->assertNotNull(app(InboundRouter::class)->route($number->e164, '+2348022222222'));
    }

    public function test_the_admin_can_take_back_credit_given_by_mistake(): void
    {
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        [, $team] = $this->tenant();

        $this->actingAs($admin)->post("/admin/workspaces/{$team->id}/credit", ['amount' => 1000])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/admin/workspaces/{$team->id}/credit", ['amount' => -990])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/admin/workspaces/{$team->id}/credit", ['amount' => 0])->assertSessionHasErrors('amount');

        $this->assertSame(1000, app(Credits::class)->balanceCents($team->id));
        $this->assertStringNotContainsString('boss@example.com', UsageEntry::withoutGlobalScopes()->pluck('description')->implode(' '));
    }

    public function test_a_file_saved_by_excel_is_read_and_people_listed_twice_are_one(): void
    {
        [, $team] = $this->tenant();
        CallingSetting::forTeam($team->id)->update(['country' => 'NG']);
        $csv = "\xEF\xBB\xBFFull Name;Phone Number;Company\r\n\"Obi, Ada\";08031234567;\"Two\r\nLines\"\r\nBola;2.34803E+12;\r\nAda;+2348031234567;Obi Stores\r\n";

        $result = app(ContactImporter::class)->import($team->id, $csv);

        $this->assertSame([1, 0, 1], [$result['created'], $result['updated'], $result['invalid']]);
        $this->assertStringContainsString('format the column as text', $result['errors'][0]);
        $this->assertSame(['Ada', 'Obi Stores', 'NG'], array_values(Contact::withoutGlobalScopes()->sole()->only(['name', 'company', 'country'])));
        $this->assertSame(1, ContactList::withoutGlobalScopes()->withCount('contacts')->sole()->contacts_count);
    }

    public function test_a_big_file_takes_few_queries_and_says_when_rows_are_left_out(): void
    {
        [, $team] = $this->tenant();
        config(['calling.limits.csv_max_rows' => 1000]);
        $rows = implode("\n", array_map(fn (int $i) => '+23480'.str_pad((string) $i, 8, '0', STR_PAD_LEFT).",Person {$i},yes", range(1, 1200)));
        DB::enableQueryLog();

        $result = app(ContactImporter::class)->import($team->id, "phone,name,consent\n".$rows);

        $this->assertLessThan(60, count(DB::getQueryLog()));
        $this->assertSame(1000, $result['created']);
        $this->assertStringContainsString('first 1,000 of 1,200', $result['errors'][0]);
        $this->assertDatabaseCount('consent_events', 1000);
    }

    public function test_a_file_nobody_could_be_read_from_is_an_error_not_a_success(): void
    {
        [$user, $team] = $this->tenant();

        $this->actingAs($user)->post("/{$team->slug}/calling/contacts/import", ['new_list' => 'May', 'file' => UploadedFile::fake()->createWithContent('a.csv', "city\nLagos\n")])
            ->assertSessionHas('error')->assertSessionMissing('success');
    }

    public function test_a_deleted_contact_who_refused_stays_blocked(): void
    {
        [$user, $team] = $this->tenant();
        $contact = $this->contact($team);
        $this->actingAs($user)->post("/{$team->slug}/calling/contacts/{$contact->id}/do-not-call");
        $call = $this->madeCall($team, ['contact_id' => $contact->id]);

        $this->actingAs($user)->delete("/{$team->slug}/calling/contacts/{$contact->id}")->assertSessionHas('success');

        $this->assertNull(Contact::withoutGlobalScopes()->find($contact->id));
        $this->assertNotNull($call->fresh());
        $this->assertTrue(Suppression::withoutGlobalScopes()->where('phone_e164', $contact->phone_e164)->exists());
    }

    public function test_an_agent_is_told_to_be_honest_about_what_it_is_and_what_it_does_not_know(): void
    {
        [, $team] = $this->tenant();

        $prompt = app(PromptBuilder::class)->build($this->agent($team));

        $this->assertStringContainsString('say you are an AI assistant if asked', $prompt);
        $this->assertStringContainsString('Never guess', $prompt);
    }

    public function test_a_customer_can_buy_credit_and_the_platform_is_told_it_needs_none(): void
    {
        config(['calling.payments.paystack.secret_key' => 'sk_test']);
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        [$user, $team] = $this->tenant();

        $this->actingAs($user)->get("/{$team->slug}/calling/billing")->assertInertia(fn ($page) => $page->where('isPlatform', false)->where('gateways.0.key', 'paystack'));
        $this->actingAs($admin)->get("/{$admin->currentTeam->slug}/calling/billing")->assertInertia(fn ($page) => $page->where('isPlatform', true));
    }

    public function test_the_guide_is_for_the_admin_fills_in_the_figures_and_never_shows_a_key(): void
    {
        config(['calling.payments.paystack.secret_key' => 'sk_test_secret', 'calling.billing.price_cents_per_minute' => 17]);
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        [$user] = $this->tenant();

        $this->actingAs($user)->get('/admin/guide')->assertNotFound();
        $page = $this->actingAs($admin)->get('/admin/guide')->assertOk()->assertDontSee('sk_test_secret');

        $html = implode('', array_column($page->inertiaProps('chapters'), 'html'));
        $this->assertCount(15, $page->inertiaProps('chapters'));
        $this->assertStringContainsString('$0.17', $html);
        $this->assertStringContainsString('<ol class="flow">', $html);
        $this->assertDoesNotMatchRegularExpression('/\{\{\w+\}\}/', $html);
        $payments = collect($page->inertiaProps('checks'))->firstWhere('label', 'Payments are live');
        $this->assertFalse($payments['ok']);
    }
}

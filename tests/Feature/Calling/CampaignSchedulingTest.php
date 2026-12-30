<?php

namespace Tests\Feature\Calling;

use App\Calling\Calls\CallEventProcessor;
use App\Calling\Calls\CallFinalizer;
use App\Calling\Calls\CallPlacer;
use App\Calling\Calls\ConversationMemory;
use App\Calling\Campaigns\CampaignScheduler;
use App\Calling\Compliance\ComplianceGate;
use App\Calling\Data\CallState;
use App\Calling\Data\ParsedEvent;
use App\Calling\Enums\CallEventType;
use App\Calling\Enums\CallOutcome;
use App\Calling\Enums\CallStatus;
use App\Calling\Outbox\OutboxDispatcher;
use App\Jobs\PlaceCallJob;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\PhoneNumber;
use App\Models\Suppression;
use App\Models\SystemFailure;
use App\Models\UsageEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class CampaignSchedulingTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private $team;

    private $owner;

    private $campaign;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
        Queue::fake();
        // Wednesday 10:00 in Lagos (UTC+1) = 09:00 UTC.
        Carbon::setTestNow('2026-12-09 09:00:00');

        [$this->owner, $this->team] = $this->tenant();
        $this->grantCredit($this->team);
        $this->campaign = $this->campaign($this->team, $this->agent($this->team), $this->number($this->team));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function enrolled(array $contact = [], array $cc = []): CampaignContact
    {
        return $this->enroll($this->campaign, $this->contact($this->team, $contact), $cc);
    }

    private function decide(CampaignContact $cc, ?Carbon $now = null)
    {
        return app(ComplianceGate::class)->check($this->campaign, $cc->fresh(), $cc->contact()->first(), $now);
    }

    public function test_a_normal_contact_inside_calling_hours_is_dialed(): void
    {
        $this->enrolled();

        $stats = app(CampaignScheduler::class)->dispatchForCampaign($this->campaign);

        $this->assertSame(['queued' => 1, 'blocked' => 0, 'deferred' => 0], $stats);
        Queue::assertPushed(PlaceCallJob::class, 1);
        $call = Call::withoutGlobalScopes()->first();
        $this->assertSame('queued', $call->status);
        $this->assertFalse($call->is_test);
        $this->assertSame('+2348011112222', $call->from_number);
    }

    public function test_calling_hours_are_judged_in_the_contacts_own_time_zone(): void
    {
        $lagos = $this->enrolled();                                  // +234 => Africa/Lagos, 10:00 now
        $newYork = $this->enrolled(['phone_e164' => '+12125550123']); // New York, 04:00 now

        $this->assertTrue($this->decide($lagos)->allowed());
        $this->assertSame('outside_calling_hours', $this->decide($newYork)->reason);
        $this->assertTrue($this->decide($newYork)->deferred(), 'outside hours waits, it is not a permanent block');
    }

    public function test_calling_hours_end_is_exclusive_and_days_are_enforced(): void
    {
        $cc = $this->enrolled();

        $this->assertTrue($this->decide($cc, Carbon::parse('2026-12-09 15:59:00'))->allowed()); // 16:59 Lagos
        $this->assertSame('outside_calling_hours', $this->decide($cc, Carbon::parse('2026-12-09 16:00:00'))->reason); // 17:00 Lagos
        $this->assertSame('outside_calling_hours', $this->decide($cc, Carbon::parse('2026-12-09 07:59:00'))->reason); // 08:59 Lagos
        $this->assertSame('outside_calling_hours', $this->decide($cc, Carbon::parse('2026-12-12 09:00:00'))->reason); // Saturday
    }

    public function test_unknown_time_zone_waits_instead_of_guessing(): void
    {
        $cc = $this->enrolled(['phone_e164' => '+998901234567']); // no mapping

        $this->assertSame('timezone_unknown', $this->decide($cc)->reason);
    }

    public function test_do_not_call_suppression_and_revoked_consent_are_permanent_blocks(): void
    {
        $dnc = $this->enrolled(['do_not_call' => true]);
        $suppressed = $this->enrolled();
        Suppression::withoutGlobalScopes()->create(['team_id' => $this->team->id, 'phone_e164' => $suppressed->contact->phone_e164, 'reason' => 'manual']);
        $revoked = $this->enrolled(['consent_status' => 'revoked']);
        $unknown = $this->enrolled(['consent_status' => 'unknown']);

        $this->assertSame('do_not_call', $this->decide($dnc)->reason);
        $this->assertSame('suppressed', $this->decide($suppressed)->reason);
        $this->assertSame('opted_out', $this->decide($revoked)->reason);
        $this->assertTrue($this->decide($dnc)->blocked());
        $this->assertTrue($this->decide($unknown)->allowed());

        $stats = app(CampaignScheduler::class)->dispatchForCampaign($this->campaign);
        $this->assertSame(3, $stats['blocked']);
        $this->assertSame(1, $stats['queued']);
        $this->assertSame('skipped', $dnc->fresh()->status);
    }

    public function test_the_suppression_list_of_another_tenant_does_not_block_this_one(): void
    {
        [, $other] = $this->tenant();
        $cc = $this->enrolled();
        Suppression::withoutGlobalScopes()->create(['team_id' => $other->id, 'phone_e164' => $cc->contact->phone_e164, 'reason' => 'manual']);

        $this->assertTrue($this->decide($cc)->allowed());
    }

    public function test_invalid_numbers_and_country_rules_block(): void
    {
        $bad = $this->enrolled(['phone_e164' => '0803']);
        $ng = $this->enrolled();
        CallingSetting::forTeam($this->team->id)->update(['blocked_countries' => ['NG']]);

        $this->assertSame('invalid_number', $this->decide($bad)->reason);
        $this->assertSame('country_blocked', $this->decide($ng)->reason);

        CallingSetting::forTeam($this->team->id)->update(['blocked_countries' => null, 'allowed_countries' => ['GH']]);
        $this->assertSame('country_not_allowed', $this->decide($ng)->reason);
    }

    public function test_kill_switches_and_campaign_state_stop_all_dialing(): void
    {
        $cc = $this->enrolled();

        config(['calling.kill_switch' => true]);
        $this->assertSame('global_kill_switch', $this->decide($cc)->reason);
        config(['calling.kill_switch' => false]);

        CallingSetting::forTeam($this->team->id)->update(['kill_switch' => true]);
        $this->assertSame('team_kill_switch', $this->decide($cc)->reason);
        CallingSetting::forTeam($this->team->id)->update(['kill_switch' => false]);

        $this->campaign->update(['status' => 'paused']);
        $this->assertSame('campaign_not_running', $this->decide($cc->fresh())->reason);
    }

    public function test_no_credit_defers(): void
    {
        UsageEntry::withoutGlobalScopes()->where('team_id', $this->team->id)->delete();
        $cc = $this->enrolled();

        $this->assertSame('insufficient_credits', $this->decide($cc)->reason);
    }

    public function test_attempts_are_capped(): void
    {
        $cc = $this->enrolled([], ['attempts' => 2]);

        $this->assertSame('max_attempts', $this->decide($cc)->reason);
    }

    public function test_daily_limit_defers_and_test_calls_do_not_count(): void
    {
        $this->campaign->update(['daily_call_limit' => 2]);
        $cc = $this->enrolled();
        foreach ([false, false] as $i => $test) {
            Call::withoutGlobalScopes()->create(['team_id' => $this->team->id, 'campaign_id' => $this->campaign->id, 'idempotency_key' => "k{$i}", 'to_number' => '+2348000000000', 'is_test' => $test]);
        }
        $this->assertSame('daily_limit_reached', $this->decide($cc)->reason);

        Call::withoutGlobalScopes()->where('idempotency_key', 'k1')->update(['is_test' => true]);
        $this->assertTrue($this->decide($cc)->allowed());
    }

    public function test_concurrency_limit_caps_how_many_calls_are_queued(): void
    {
        $this->campaign->update(['max_concurrent' => 2]);
        foreach (range(1, 5) as $i) {
            $this->enrolled();
        }

        $scheduler = app(CampaignScheduler::class);
        $this->assertSame(2, $scheduler->dispatchForCampaign($this->campaign)['queued']);
        $this->assertSame(0, $scheduler->dispatchForCampaign($this->campaign)['queued'], 'both slots are taken until those calls finish');
        $this->assertSame(3, CampaignContact::withoutGlobalScopes()->where('status', 'pending')->count());
    }

    public function test_tenant_wide_concurrency_ceiling_applies_across_campaigns(): void
    {
        config(['calling.limits.tenant_max_concurrent' => 1]);
        $this->enrolled();
        $this->enrolled();

        $this->assertSame(1, app(CampaignScheduler::class)->dispatchForCampaign($this->campaign)['queued']);
    }

    public function test_calls_per_minute_rate_limit_spreads_dialing(): void
    {
        $this->campaign->update(['calls_per_minute' => 1, 'max_concurrent' => 10]);
        $this->enrolled();
        $this->enrolled();
        $scheduler = app(CampaignScheduler::class);

        $this->assertSame(1, $scheduler->dispatchForCampaign($this->campaign)['queued']);
        Call::withoutGlobalScopes()->update(['status' => 'completed']); // concurrency is free, but the minute budget is not
        $this->assertSame(0, $scheduler->dispatchForCampaign($this->campaign)['queued']);

        Carbon::setTestNow(now()->addSeconds(61));
        $this->assertSame(1, $scheduler->dispatchForCampaign($this->campaign->fresh())['queued']);
    }

    public function test_an_unpublished_agent_or_inactive_number_means_nothing_is_dialed(): void
    {
        $this->enrolled();
        $this->campaign->agent->update(['status' => 'draft']);

        $this->assertSame(0, app(CampaignScheduler::class)->dispatchForCampaign($this->campaign->fresh())['queued']);
    }

    public function test_no_answer_retries_with_exponential_backoff_then_exhausts(): void
    {
        $cc = $this->enrolled();
        $this->campaign->update(['max_attempts' => 3, 'retry_interval_minutes' => 60, 'retry_backoff_multiplier' => 2]);
        $finalizer = app(CallFinalizer::class);

        $make = fn () => Call::withoutGlobalScopes()->create(['team_id' => $this->team->id, 'campaign_id' => $this->campaign->id, 'campaign_contact_id' => $cc->id, 'contact_id' => $cc->contact_id, 'idempotency_key' => uniqid(), 'to_number' => $cc->contact->phone_e164]);

        $finalizer->finalize($make(), CallOutcome::NoAnswer);
        $cc->refresh();
        $this->assertSame(['pending', 1], [$cc->status, $cc->attempts]);
        $this->assertEquals(now()->addMinutes(60), $cc->next_attempt_at);

        $finalizer->finalize($make(), CallOutcome::NoAnswer);
        $cc->refresh();
        $this->assertSame(2, $cc->attempts);
        $this->assertEquals(now()->addMinutes(120), $cc->next_attempt_at);

        // Not due yet: nothing is queued until the retry time.
        $this->assertSame(0, app(CampaignScheduler::class)->dispatchForCampaign($this->campaign)['queued']);

        $finalizer->finalize($make(), CallOutcome::NoAnswer);
        $this->assertSame('exhausted', $cc->fresh()->status);
    }

    public function test_conversations_with_a_result_are_never_retried(): void
    {
        $cc = $this->enrolled();
        $call = Call::withoutGlobalScopes()->create(['team_id' => $this->team->id, 'campaign_id' => $this->campaign->id, 'campaign_contact_id' => $cc->id, 'contact_id' => $cc->contact_id, 'idempotency_key' => 'z', 'to_number' => '+2348030000001']);

        app(CallFinalizer::class)->finalize($call, CallOutcome::NotInterested);

        $this->assertSame('completed', $cc->fresh()->status);
        $this->assertSame('completed', $this->campaign->fresh()->status, 'the campaign completes as soon as its last call settles');
    }

    public function test_call_history_can_be_limited_to_one_campaign(): void
    {
        $cc = $this->enrolled();
        $mine = Call::withoutGlobalScopes()->create(['team_id' => $this->team->id, 'campaign_id' => $this->campaign->id, 'campaign_contact_id' => $cc->id, 'contact_id' => $cc->contact_id, 'idempotency_key' => 'h1', 'to_number' => '+2348030000001', 'status' => 'completed']);
        Call::withoutGlobalScopes()->create(['team_id' => $this->team->id, 'idempotency_key' => 'h2', 'to_number' => '+2348030000002', 'status' => 'completed']);

        $this->actingAs($this->owner)->get("/{$this->team->slug}/calling/calls?campaign={$this->campaign->id}")->assertInertia(fn ($page) => $page
            ->where('campaign.id', $this->campaign->id)->where('calls.total', 1)->where('calls.data.0.id', $mine->id));
    }

    public function test_the_campaign_page_says_who_is_calling_who_will_retry_and_who_is_done(): void
    {
        $retry = $this->enrolled();
        $retry->update(['status' => 'pending', 'attempts' => 1, 'last_outcome' => 'no_answer', 'next_attempt_at' => now()->addMinutes(30)]);
        $done = $this->enrolled();
        $done->update(['status' => 'completed', 'attempts' => 1, 'last_outcome' => 'not_interested']);
        $fresh = $this->enrolled();

        $this->actingAs($this->owner)->get("/{$this->team->slug}/calling/campaigns/{$this->campaign->id}")->assertInertia(fn ($page) => $page
            ->component('calling/CampaignDetail')->where('summary.total', 3)->where('summary.retrying', 1)->where('summary.done', 1)->where('summary.waiting', 1)
            ->where('people.total', 3));
        $this->assertNotNull($fresh);
    }

    public function test_a_follow_up_campaign_takes_only_the_chosen_people_and_leaves_the_original_alone(): void
    {
        $callback = $this->enrolled();
        $callback->update(['status' => 'pending', 'attempts' => 1, 'last_outcome' => 'callback_requested']);
        $notInterested = $this->enrolled();
        $notInterested->update(['status' => 'completed', 'attempts' => 1, 'last_outcome' => 'not_interested']);

        $this->actingAs($this->owner)->get("/{$this->team->slug}/calling/campaigns/{$this->campaign->id}?result=callback_requested")
            ->assertInertia(fn ($page) => $page->where('people.total', 1)->where('results.callback_requested', 1));

        $this->actingAs($this->owner)->post("/{$this->team->slug}/calling/campaigns/{$this->campaign->id}/follow-up", ['name' => 'Callbacks', 'result' => 'callback_requested'])->assertRedirect();

        $new = Campaign::withoutGlobalScopes()->where('name', 'Callbacks')->firstOrFail();
        $this->assertSame('draft', $new->status);
        $this->assertSame($this->campaign->agent_id, $new->agent_id);
        $this->assertSame([$callback->contact_id], $new->campaignContacts()->withoutGlobalScopes()->pluck('contact_id')->all());
        $this->assertSame(2, $this->campaign->campaignContacts()->withoutGlobalScopes()->count());
        $this->actingAs($this->owner)->post("/{$this->team->slug}/calling/campaigns/{$this->campaign->id}/follow-up", ['name' => 'X', 'result' => 'nonsense'])->assertStatus(422);
    }

    public function test_the_agent_is_reminded_of_earlier_real_conversations_with_the_same_person(): void
    {
        $cc = $this->enrolled();
        Call::withoutGlobalScopes()->create(['team_id' => $this->team->id, 'campaign_id' => $this->campaign->id, 'campaign_contact_id' => $cc->id, 'contact_id' => $cc->contact_id, 'idempotency_key' => 'm1', 'to_number' => '+2348030000001', 'status' => 'completed', 'outcome' => 'callback_requested', 'summary' => 'Wants a call after the weekend about the course.']);
        Call::withoutGlobalScopes()->create(['team_id' => $this->team->id, 'contact_id' => $cc->contact_id, 'idempotency_key' => 'm2', 'to_number' => '+2348030000001', 'status' => 'completed', 'outcome' => 'interested', 'summary' => 'A test call.', 'is_test' => true]);

        $memory = ConversationMemory::about($this->team->id, $cc->contact_id);

        $this->assertStringContainsString('Wants a call after the weekend', $memory);
        $this->assertStringContainsString('callback requested', $memory);
        $this->assertStringNotContainsString('A test call', $memory);
        $this->assertSame('', ConversationMemory::about($this->team->id, null));
    }

    public function test_two_campaigns_never_ring_the_same_person_together(): void
    {
        $cc = $this->enrolled();
        $second = $this->campaign($this->team, $this->campaign->agent, $this->campaign->phoneNumber, ['name' => 'Second']);
        $again = $this->enroll($second, $cc->contact);
        $free = $this->enroll($second, $this->contact($this->team));
        $run = fn () => app(CampaignScheduler::class)->dispatchDue();
        $calls = fn (Campaign $campaign) => Call::withoutGlobalScopes()->where('campaign_id', $campaign->id)->pluck('campaign_contact_id')->all();

        $run();
        $this->assertSame([$cc->id], $calls($this->campaign));
        $this->assertSame([$free->id], $calls($second), 'the next person goes ahead');

        app(CallFinalizer::class)->finalize(Call::withoutGlobalScopes()->firstWhere('campaign_id', $this->campaign->id), CallOutcome::Interested);
        $this->travel(6)->minutes();
        $run();
        $this->assertNotContains($again->id, $calls($second), 'not straight after the other campaign');

        $this->travel(31)->minutes();
        $run();
        $this->assertContains($again->id, $calls($second), 'but each campaign does call them');
    }

    public function test_a_new_campaign_can_leave_out_people_in_another_unfinished_one(): void
    {
        config(['inertia.ssr.enabled' => false]);
        $taken = $this->enrolled()->contact_id;
        $free = $this->contact($this->team)->id;
        $people = ['contact_ids' => [$taken, $free]];
        $base = "/{$this->team->slug}/calling/campaigns";
        $data = $people + ['agent_id' => $this->campaign->agent_id, 'timezone' => 'Africa/Lagos', 'calling_hours_start' => '09:00', 'calling_hours_end' => '17:00', 'calling_days' => [1]];
        $inside = fn (string $name) => CampaignContact::withoutGlobalScopes()->where('campaign_id', Campaign::withoutGlobalScopes()->firstWhere('name', $name)->id)->pluck('contact_id')->sort()->values()->all();

        $this->actingAs($this->owner)->postJson("{$base}/audience", $people)->assertJson(['will_call' => 2, 'elsewhere' => 0]);
        $this->actingAs($this->owner)->postJson("{$base}/audience", $people + ['skip_other_campaigns' => true])->assertJson(['will_call' => 1, 'elsewhere' => 1]);

        $this->actingAs($this->owner)->post($base, ['name' => 'Fresh', 'skip_other_campaigns' => true] + $data)->assertSessionHasNoErrors();
        $this->assertSame([$free], $inside('Fresh'));
        $this->actingAs($this->owner)->post($base, ['name' => 'Everyone'] + $data)->assertSessionHasNoErrors();
        $this->assertSame([$taken, $free], $inside('Everyone'));

        Campaign::withoutGlobalScopes()->update(['status' => 'completed']);
        $this->actingAs($this->owner)->postJson("{$base}/audience", $people + ['skip_other_campaigns' => true])->assertJson(['will_call' => 2, 'elsewhere' => 0]);
    }

    public function test_calls_and_people_are_filtered_and_exported_for_their_own_workspace_only(): void
    {
        config(['inertia.ssr.enabled' => false]);
        $call = fn (CampaignContact $cc, string $outcome, array $more = []) => Call::withoutGlobalScopes()->create($more + ['team_id' => $cc->team_id, 'campaign_id' => $cc->campaign_id, 'campaign_contact_id' => $cc->id, 'contact_id' => $cc->contact_id, 'idempotency_key' => uniqid(), 'from_number' => '+2348011112222', 'to_number' => $cc->contact->phone_e164, 'status' => 'completed', 'outcome' => $outcome]);
        $ngozi = $this->enrolled(['name' => 'Ngozi', 'phone_e164' => '+2348030009991'], ['status' => 'completed', 'last_outcome' => 'interested', 'attempts' => 1]);
        $sly = $this->enrolled(['name' => '=HYPERLINK("x")', 'phone_e164' => '+2348030009992'], ['status' => 'exhausted', 'last_outcome' => 'no_answer', 'attempts' => 2]);
        $call($ngozi, 'interested', ['summary' => 'Wants, a "demo"']);
        $call($sly, 'no_answer');
        [$stranger, $other] = $this->tenant();
        $theirs = $this->campaign($other, $this->agent($other), $this->number($other, ['e164' => '+2348011113333']));
        $call($this->enroll($theirs, $this->contact($other, ['name' => 'Secret'])), 'interested');

        $url = "/{$this->team->slug}/calling";
        $this->actingAs($this->owner)->get("{$url}/calls?result=interested&q=Ngo&days=7")->assertInertia(fn ($page) => $page->where('calls.total', 1)->where('calls.data.0.contact.name', 'Ngozi'));
        $this->actingAs($this->owner)->get("{$url}/calls?campaign={$theirs->id}")->assertInertia(fn ($page) => $page->where('calls.total', 0));

        $all = $this->actingAs($this->owner)->get("{$url}/calls/export")->assertOk()->streamedContent();
        $this->assertStringContainsString('"Wants, a ""demo"""', $all);
        $this->assertStringContainsString('+2348030009991', $all);
        $this->assertStringContainsString("'=HYPERLINK", $all, 'never run as a formula');
        $this->assertStringNotContainsString('Secret', $all);
        $this->assertStringNotContainsString('+2348011112222', $all, 'the line we call from may be shared');
        $this->assertStringNotContainsString('HYPERLINK', $this->actingAs($this->owner)->get("{$url}/calls/export?result=interested")->streamedContent());

        $this->assertStringContainsString('When (Africa/Lagos)', $this->actingAs($this->owner)->get("{$url}/calls/export?tz=Africa/Lagos")->streamedContent());
        $this->actingAs($this->owner)->get("{$url}/calls/export?tz=nonsense")->assertOk();

        $people = "{$url}/campaigns/{$this->campaign->id}";
        $this->actingAs($this->owner)->get("{$people}?result=done")->assertInertia(fn ($page) => $page->where('people.total', 1)->where('results.gave_up', 1));
        $done = $this->actingAs($this->owner)->get("{$people}/export?result=done")->assertOk()->streamedContent();
        $this->assertStringContainsString('Ngozi,+2348030009991,Done,Interested,1', $done);
        $this->assertStringNotContainsString('HYPERLINK', $done);
        $this->actingAs($stranger)->get("/{$other->slug}/calling/campaigns/{$this->campaign->id}/export")->assertNotFound();
    }

    public function test_someone_who_hangs_up_before_talking_is_tried_again_but_a_refusal_is_final(): void
    {
        $result = function (string $said, int $seconds = 10, string $reason = 'user_hangup') {
            $cc = $this->enrolled(['phone_e164' => '+23480300'.random_int(10000, 99999)]);
            $call = Call::withoutGlobalScopes()->create(['team_id' => $this->team->id, 'campaign_id' => $this->campaign->id, 'campaign_contact_id' => $cc->id, 'contact_id' => $cc->contact_id, 'idempotency_key' => uniqid(), 'to_number' => '+2348030000001', 'provider_call_id' => uniqid('p'), 'status' => 'in_progress']);
            app(CallEventProcessor::class)->process(new ParsedEvent('x', CallEventType::Analyzed, $call->provider_call_id, [], new CallState($call->provider_call_id, CallStatus::Completed, $reason, $seconds, 'They left.', [['role' => 'user', 'content' => $said]], null, ['interested' => false])));

            return [$call->refresh()->outcome, $cc->refresh()->status];
        };

        $this->assertSame(['hung_up', 'pending'], $result('Hello? (unintelligible audio)'));
        $this->assertSame(['not_interested', 'completed'], $result('No.'));
        $this->assertSame(['not_interested', 'completed'], $result('Hello?', 40));
        $this->assertSame(['not_interested', 'completed'], $result('Hello?', 10, 'agent_hangup'));
        $this->assertSame(['not_interested', 'completed'], $result('I already told you people about this'));
    }

    public function test_a_call_keeps_the_time_of_each_step_and_only_the_admin_sees_that_we_had_to_ask(): void
    {
        config(['app.admin_email' => 'boss@example.com', 'inertia.ssr.enabled' => false]);
        $cc = $this->enrolled();
        $call = Call::withoutGlobalScopes()->create(['team_id' => $this->team->id, 'campaign_id' => $this->campaign->id, 'campaign_contact_id' => $cc->id, 'contact_id' => $cc->contact_id, 'idempotency_key' => 't', 'to_number' => '+2348030000001', 'provider_call_id' => 'p1', 'status' => 'queued']);
        $this->travel(5)->seconds();
        $call->update(['status' => 'dialing', 'started_at' => now()]);
        $picked = now()->addSeconds(10);
        $this->travel(3)->minutes();
        $over = new ParsedEvent('poll:p1', CallEventType::Analyzed, 'p1', [], new CallState('p1', CallStatus::Completed, 'agent_hangup', 30, 'Done.', [], null, ['interested' => true], null, $picked, $picked->copy()->addSeconds(30)));
        app(CallEventProcessor::class)->process($over);
        $this->travel(1)->hours();
        app(CallEventProcessor::class)->process($over);

        $url = "/{$this->team->slug}/calling/calls/{$call->id}";
        $steps = collect($this->actingAs($this->owner)->get($url)->assertOk()->inertiaProps('timeline'));
        $this->assertSame(['queued', 'dialed', 'connected', 'ended', 'heard', 'result'], $steps->pluck('step')->all());
        $this->assertSame(['09:00:00', '09:00:05', '09:00:15', '09:00:45', '09:03:05', '09:03:05'], $steps->map(fn ($s) => substr($s['at'], 11, 8))->all());
        $this->assertNull($steps->firstWhere('step', 'heard')['note']);

        $this->owner->forceFill(['email' => 'boss@example.com'])->save();
        $this->assertStringContainsString('the app asked for it', collect($this->actingAs($this->owner->fresh())->get($url)->inertiaProps('timeline'))->firstWhere('step', 'heard')['note']);
    }

    public function test_an_opt_out_during_a_call_adds_the_number_to_the_do_not_call_list(): void
    {
        $cc = $this->enrolled();
        $call = Call::withoutGlobalScopes()->create(['team_id' => $this->team->id, 'campaign_id' => $this->campaign->id, 'campaign_contact_id' => $cc->id, 'contact_id' => $cc->contact_id, 'idempotency_key' => 'o', 'to_number' => $cc->contact->phone_e164]);

        app(CallFinalizer::class)->finalize($call, CallOutcome::OptedOut);

        $this->assertTrue($cc->contact->fresh()->do_not_call);
        $this->assertSame('revoked', $cc->contact->fresh()->consent_status);
        $this->assertTrue(Suppression::withoutGlobalScopes()->where('team_id', $this->team->id)->where('phone_e164', $cc->contact->phone_e164)->exists());
        $this->assertDatabaseCount('consent_events', 1);
    }

    public function test_finalizing_twice_does_not_double_count_or_double_bill(): void
    {
        $cc = $this->enrolled();
        $call = Call::withoutGlobalScopes()->create(['team_id' => $this->team->id, 'campaign_id' => $this->campaign->id, 'campaign_contact_id' => $cc->id, 'contact_id' => $cc->contact_id, 'idempotency_key' => 'd', 'to_number' => '+2348030000001']);
        $f = app(CallFinalizer::class);

        $f->finalize($call, CallOutcome::NoAnswer);
        $f->finalize($call->fresh(), CallOutcome::NoAnswer);

        $this->assertSame(1, $cc->fresh()->attempts);
        $this->assertDatabaseCount('outbox_messages', 1);
    }

    public function test_a_campaign_with_nothing_left_to_do_completes(): void
    {
        $cc = $this->enrolled();
        $cc->update(['status' => 'completed']);

        app(CampaignScheduler::class)->dispatchDue();

        $this->assertSame('completed', $this->campaign->fresh()->status);
    }

    public function test_one_broken_campaign_does_not_stop_the_others(): void
    {
        [, $other] = $this->tenant();
        $this->grantCredit($other);
        $theirs = $this->campaign($other, $this->agent($other), $this->number($other, ['e164' => '+2348099999999']));
        $this->enroll($theirs, $this->contact($other));
        $this->enrolled();
        $broken = $this->campaign->id;
        Call::creating(fn (Call $call) => $call->campaign_id === $broken ? throw new \RuntimeException('broken') : null);

        $stats = app(CampaignScheduler::class)->dispatchDue();

        $this->assertSame(1, $stats['queued']);
        $this->assertSame($this->team->id, SystemFailure::query()->where('message', 'broken')->sole()->team_id);
        $this->assertSame('pending', CampaignContact::withoutGlobalScopes()->where('campaign_id', $broken)->sole()->status);
    }

    public function test_people_who_must_wait_do_not_hold_up_the_ones_behind_them(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->enrolled(['timezone' => 'Pacific/Auckland']); // night there
        }
        $ready = $this->enrolled();

        app(CampaignScheduler::class)->dispatchDue();
        app(CampaignScheduler::class)->dispatchDue();

        $this->assertSame('queued', $ready->fresh()->status);
    }

    public function test_a_waiting_call_is_checked_again_before_dialing(): void
    {
        $this->enrolled();
        app(CampaignScheduler::class)->dispatchDue();
        $call = Call::withoutGlobalScopes()->sole();
        $this->campaign->update(['status' => 'paused']);

        $this->assertFalse(app(CallPlacer::class)->place($call));
        $this->assertSame(['cancelled', 'campaign_not_running'], [$call->fresh()->status, $call->fresh()->error]);
        $this->assertSame(['pending', 0], [$call->campaignContact->fresh()->status, $call->campaignContact->fresh()->attempts]);

        $this->campaign->update(['status' => 'running']);
        $again = Call::withoutGlobalScopes()->create([...$call->only(['team_id', 'campaign_id', 'campaign_contact_id', 'contact_id', 'agent_id', 'from_number', 'to_number']), 'idempotency_key' => 'again', 'status' => 'queued']);
        $call->campaignContact->update(['status' => 'queued']);
        $call->contact->update(['do_not_call' => true]);

        $this->assertFalse(app(CallPlacer::class)->place($again));
        $this->assertSame(['skipped', 'do_not_call'], [$call->campaignContact->fresh()->status, $call->campaignContact->fresh()->skip_reason]);
    }

    public function test_a_call_whose_dialing_was_never_confirmed_is_not_dialed_again_at_once(): void
    {
        config(['calling.providers.voice_agent.retell.credentials' => ['api_key' => 'r']]);
        PhoneNumber::withoutGlobalScopes()->update(['voice_provider' => 'retell']);
        $this->campaign->agent->forceFill(['voice_provider' => 'retell', 'provider_agent_id' => 'agent_r'])->save();
        $cc = $this->enrolled();
        app(CampaignScheduler::class)->dispatchDue();
        $call = Call::withoutGlobalScopes()->sole();
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out after 30001 milliseconds with 0 bytes received'));

        $job = new PlaceCallJob($call->id);
        $job->withFakeQueueInteractions();
        $job->handle(app(CallPlacer::class));
        $job->assertFailed();
        $job->failed($job->job->failedWith);

        $this->assertSame('failed', $call->fresh()->status);
        $this->assertSame(['pending', 1], [$cc->fresh()->status, $cc->fresh()->attempts]);
        $this->assertTrue($cc->fresh()->next_attempt_at->greaterThan(now()->addMinutes(30)));
    }

    public function test_a_call_whose_report_was_lost_is_looked_up_and_billed(): void
    {
        $cc = $this->enrolled([], ['status' => 'queued']);
        $call = Call::withoutGlobalScopes()->create(['team_id' => $this->team->id, 'campaign_id' => $this->campaign->id, 'campaign_contact_id' => $cc->id, 'contact_id' => $cc->contact_id, 'idempotency_key' => 'lost', 'to_number' => '+2348030000001', 'status' => 'in_progress', 'voice_provider' => 'fake', 'provider_call_id' => 'fake-lost']);
        Call::withoutGlobalScopes()->whereKey($call->id)->update(['updated_at' => now()->subHour()]);

        app(CampaignScheduler::class)->reapStaleCalls();
        app(OutboxDispatcher::class)->dispatchPending();

        $this->assertSame(['completed', 42], [$call->fresh()->status, $call->fresh()->duration_seconds]);
        $this->assertSame(-15, UsageEntry::withoutGlobalScopes()->where('call_id', $call->id)->sole()->amount_cents);
        $this->assertSame('completed', $cc->fresh()->status);
    }

    public function test_a_nearly_empty_balance_starts_only_the_calls_it_can_pay_for(): void
    {
        UsageEntry::withoutGlobalScopes()->delete();
        $this->grantCredit($this->team, 30); // two minutes
        for ($i = 0; $i < 5; $i++) {
            $this->enrolled();
        }

        $this->assertSame(2, app(CampaignScheduler::class)->dispatchDue()['queued']);
    }

    public function test_stale_calls_free_their_slot_and_never_dialed_ones_keep_their_attempt(): void
    {
        $cc = $this->enrolled([], ['status' => 'queued']);
        $call = Call::withoutGlobalScopes()->create(['team_id' => $this->team->id, 'campaign_id' => $this->campaign->id, 'campaign_contact_id' => $cc->id, 'contact_id' => $cc->contact_id, 'idempotency_key' => 's', 'to_number' => '+2348030000001', 'status' => 'queued']);
        Call::withoutGlobalScopes()->whereKey($call->id)->update(['updated_at' => now()->subHour()]);

        $this->assertSame(1, app(CampaignScheduler::class)->reapStaleCalls());

        $this->assertSame('failed', $call->fresh()->status);
        $this->assertSame(['pending', 0], [$cc->fresh()->status, $cc->fresh()->attempts]);
    }

    public function test_a_finished_call_is_closed_even_when_its_report_never_arrives(): void
    {
        [, $team] = $this->tenant();
        $call = Call::withoutGlobalScopes()->create(['team_id' => $team->id, 'is_test' => true, 'idempotency_key' => 'lost-report', 'to_number' => '+2348031234567', 'voice_provider' => 'fake', 'provider_call_id' => 'ended-long-ago', 'status' => 'in_progress']);

        app(CampaignScheduler::class)->followOpenCalls();
        $this->assertSame('in_progress', $call->refresh()->status);

        $this->travel(3)->minutes();
        app(CampaignScheduler::class)->followOpenCalls();

        $this->assertSame('completed', $call->refresh()->status);
        $this->assertNotNull($call->outcome);
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calling_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->unique()->constrained()->cascadeOnDelete();
            $t->boolean('kill_switch')->default(false);
            $t->boolean('recording_enabled')->default(false);
            $t->string('mode', 20)->default('managed'); // managed (platform numbers + minutes) | byo
            $t->string('default_timezone', 64)->default('Africa/Lagos');
            $t->json('allowed_countries')->nullable();
            $t->json('blocked_countries')->nullable();
            // The owner's own number: the only destination test calls may ever use.
            $t->string('test_number', 32)->nullable();
            $t->timestamp('test_number_confirmed_at')->nullable();
            $t->unsignedSmallInteger('max_concurrent')->nullable();
            $t->unsignedSmallInteger('calls_per_minute')->nullable();
            $t->timestamps();
        });

        Schema::create('provider_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20); // voice_agent | telephony
            $t->string('provider', 40);
            $t->string('mode', 20)->default('managed'); // managed | byo
            $t->text('credentials')->nullable(); // encrypted
            $t->json('options')->nullable();
            $t->boolean('enabled')->default(true);
            $t->boolean('is_default')->default(false);
            $t->timestamps();

            $t->unique(['team_id', 'kind', 'provider']);
        });

        Schema::create('agents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('name', 191);
            $t->string('business_name', 191);
            $t->string('use_case', 60)->default('lead_qualifier');
            $t->text('objective')->nullable();
            $t->string('voice_profile_id', 60)->nullable();
            $t->string('fallback_language', 20)->default('en-US');
            $t->string('personality', 50)->default('professional');
            $t->string('speaking_speed', 20)->default('normal');
            $t->text('opening_line')->nullable();
            $t->json('knowledge')->nullable();
            $t->json('qualification_questions')->nullable();
            $t->text('restrictions')->nullable();
            $t->string('transfer_number', 32)->nullable();
            $t->string('status', 30)->default('draft');
            $t->unsignedInteger('version')->default(0);
            $t->string('voice_provider', 40)->nullable();
            $t->string('provider_agent_id', 191)->nullable();
            $t->json('provider_refs')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();

            $t->index(['team_id', 'status']);
        });

        Schema::create('agent_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $t->unsignedInteger('version');
            $t->longText('prompt');
            $t->json('snapshot');
            $t->timestamps();

            $t->unique(['agent_id', 'version']);
        });

        Schema::create('phone_numbers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('e164', 32);
            $t->string('label', 120)->nullable();
            $t->string('country', 2)->nullable();
            $t->string('telephony_provider', 40);
            $t->string('provider_number_id', 191)->nullable();
            $t->string('source', 20)->default('managed'); // managed | byo | sip
            $t->unsignedInteger('monthly_cost_cents')->default(0);
            $t->string('status', 30)->default('pending');
            $t->text('last_error')->nullable();
            $t->timestamps();

            $t->unique(['team_id', 'e164']);
        });

        Schema::create('contacts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('name', 191)->nullable();
            $t->string('phone_e164', 32);
            $t->string('email', 191)->nullable();
            $t->string('company', 191)->nullable();
            $t->string('country', 2)->nullable();
            $t->string('timezone', 64)->nullable();
            $t->string('preferred_language', 20)->nullable();
            $t->string('source', 80)->nullable();
            $t->string('consent_status', 30)->default('unknown');
            $t->string('consent_source', 120)->nullable();
            $t->text('consent_evidence')->nullable();
            $t->timestamp('consent_at')->nullable();
            $t->boolean('do_not_call')->default(false);
            $t->json('meta')->nullable();
            $t->timestamps();

            $t->unique(['team_id', 'phone_e164']);
        });

        Schema::create('consent_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
            $t->string('status', 30);
            $t->string('source', 120)->nullable();
            $t->text('evidence')->nullable();
            $t->timestamp('recorded_at');
            $t->timestamps();
        });

        // The do-not-call list: numbers that must never be dialed for this tenant.
        Schema::create('suppressions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('phone_e164', 32);
            $t->string('reason', 60);
            $t->string('source', 60)->nullable();
            $t->timestamps();

            $t->unique(['team_id', 'phone_e164']);
        });

        Schema::create('campaigns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $t->foreignId('phone_number_id')->nullable()->constrained('phone_numbers')->nullOnDelete();
            $t->string('name', 191);
            $t->string('status', 30)->default('draft');
            $t->string('timezone', 64)->default('Africa/Lagos');
            $t->string('calling_hours_start', 5)->default('09:00');
            $t->string('calling_hours_end', 5)->default('17:00');
            $t->json('calling_days')->nullable();
            $t->unsignedSmallInteger('max_concurrent')->default(2);
            $t->unsignedInteger('daily_call_limit')->default(100);
            $t->unsignedSmallInteger('calls_per_minute')->default(10);
            $t->unsignedSmallInteger('max_attempts')->default(2);
            $t->unsignedInteger('retry_interval_minutes')->default(240);
            $t->unsignedSmallInteger('retry_backoff_multiplier')->default(2);
            $t->unsignedInteger('max_call_seconds')->default(600);
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->timestamps();

            $t->index(['team_id', 'status']);
        });

        Schema::create('campaign_contacts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('campaign_id')->constrained('campaigns')->cascadeOnDelete();
            $t->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
            $t->string('status', 30)->default('pending');
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->string('last_outcome', 40)->nullable();
            $t->string('skip_reason', 80)->nullable();
            $t->timestamp('next_attempt_at')->nullable();
            $t->timestamps();

            $t->unique(['campaign_id', 'contact_id']);
            $t->index(['campaign_id', 'status', 'next_attempt_at']);
        });

        Schema::create('calls', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('campaign_id')->nullable()->constrained('campaigns')->nullOnDelete();
            $t->foreignId('campaign_contact_id')->nullable()->constrained('campaign_contacts')->nullOnDelete();
            $t->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $t->foreignId('agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $t->unsignedInteger('agent_version')->nullable();
            $t->boolean('is_test')->default(false);
            $t->string('idempotency_key', 120)->unique();
            $t->string('voice_provider', 40)->nullable();
            $t->string('telephony_provider', 40)->nullable();
            $t->string('provider_call_id', 191)->nullable()->unique();
            $t->string('from_number', 32)->nullable();
            $t->string('to_number', 32);
            $t->string('status', 30)->default('queued');
            $t->string('outcome', 40)->nullable();
            $t->string('disconnection_reason', 80)->nullable();
            $t->unsignedSmallInteger('attempt_number')->default(1);
            $t->timestamp('scheduled_at')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('ended_at')->nullable();
            $t->unsignedInteger('duration_seconds')->nullable();
            $t->longText('transcript')->nullable();
            $t->text('summary')->nullable();
            $t->unsignedSmallInteger('interest_score')->nullable();
            $t->json('analysis')->nullable();
            $t->text('recording_url')->nullable();
            $t->unsignedInteger('provider_cost_cents')->nullable();
            $t->text('error')->nullable();
            $t->timestamps();

            $t->index(['team_id', 'status']);
            $t->index(['campaign_id', 'created_at']);
        });

        // Webhook inbox: stored raw, deduplicated by event_key, processed asynchronously.
        Schema::create('provider_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 20);
            $t->string('provider', 40);
            $t->string('event_key', 191)->unique();
            $t->string('event_type', 40);
            $t->json('payload');
            $t->string('status', 20)->default('received');
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->text('error')->nullable();
            $t->timestamp('processed_at')->nullable();
            $t->timestamps();

            $t->index(['status', 'created_at']);
        });

        Schema::create('usage_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('call_id')->nullable()->constrained('calls')->nullOnDelete();
            $t->string('type', 30); // call_minutes | number_rental | credit_grant | adjustment
            $t->decimal('quantity', 12, 2)->default(0);
            $t->integer('amount_cents'); // negative = charge, positive = grant
            $t->integer('provider_cost_cents')->default(0);
            $t->string('description', 191)->nullable();
            $t->timestamps();

            $t->index(['team_id', 'type']);
            $t->unique(['call_id', 'type']);
        });

        // Transactional outbox: written in the same transaction as the state change.
        Schema::create('outbox_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $t->string('topic', 60);
            $t->json('payload');
            $t->json('delivered_to')->nullable(); // handler classes already done, so a retry skips them
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->timestamp('available_at')->nullable();
            $t->timestamp('dispatched_at')->nullable();
            $t->text('last_error')->nullable();
            $t->timestamps();

            $t->index(['dispatched_at', 'available_at']);
        });
    }

    public function down(): void
    {
        foreach (['outbox_messages', 'usage_entries', 'provider_events', 'calls', 'campaign_contacts', 'campaigns', 'suppressions', 'consent_events', 'contacts', 'phone_numbers', 'agent_versions', 'agents', 'provider_settings', 'calling_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

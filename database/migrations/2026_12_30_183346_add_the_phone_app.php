<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Columns added to existing tables carry no foreign keys, so no table with customers' data is rebuilt. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 32)->nullable();
            $table->string('country', 2)->nullable();
            $table->json('notification_settings')->nullable();
            // What they agreed to when signing up on the phone.
            $table->string('terms_version', 40)->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
        });

        // One phone someone is signed in on.
        Schema::create('mobile_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('device_name', 100);
            $table->boolean('remembered')->default(true);
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        // Each is used once. The used ones stay, so a stolen copy is noticed.
        Schema::create('mobile_refresh_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mobile_session_id')->constrained()->cascadeOnDelete();
            $table->string('token', 64)->unique(); // sha256
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::table('api_tokens', function (Blueprint $table) {
            $table->unsignedBigInteger('mobile_session_id')->nullable()->index();
        });

        // A sign-in or sign-up waiting for its 6-digit code.
        Schema::create('mobile_challenges', function (Blueprint $table) {
            $table->string('id', 40)->primary();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->text('sign_up')->nullable(); // encrypted
            $table->string('channel', 20); // email | authenticator
            $table->string('code', 64)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('sends')->default(1);
            $table->timestamp('sent_at');
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        Schema::create('mobile_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Alerts stop with the sign-in they belong to.
            $table->foreignId('mobile_session_id')->constrained()->cascadeOnDelete();
            $table->string('device_id', 64)->unique();
            $table->string('platform', 10);
            $table->string('push_token', 255)->nullable();
            $table->string('voip_token', 255)->nullable();
            $table->string('app_version', 20)->nullable();
            $table->string('locale', 20)->nullable();
            $table->string('time_zone', 64)->nullable();
            $table->timestamps();
        });

        // Changes already made, so a phone that sends one twice does not do it twice.
        Schema::create('mobile_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 100);
            $table->string('fingerprint', 64);
            $table->unsignedSmallInteger('status')->nullable(); // null while it is being done
            $table->longText('body')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'key']);
            $table->index('created_at');
        });

        Schema::create('app_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // attention | missed | campaign | credit | weekly
            $table->string('title', 160);
            $table->string('body', 300);
            $table->unsignedBigInteger('call_id')->nullable()->index();
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['team_id', 'user_id', 'read_at']);
        });

        Schema::table('calls', function (Blueprint $table) {
            // Someone on the team dealt with it.
            $table->timestamp('handled_at')->nullable();
            $table->unsignedBigInteger('handled_by')->nullable();
            // Seconds into the recording at which each line of the transcript starts.
            $table->json('turn_times')->nullable();
            $table->json('waveform')->nullable();
        });

        Schema::table('campaigns', function (Blueprint $table) {
            // What this campaign's calls are for, told to the agent on each call.
            $table->text('brief')->nullable();
            // The phone's form as it was left, so a half-finished draft opens the same way.
            $table->json('setup')->nullable();
            $table->unsignedBigInteger('consent_confirmed_by')->nullable();
            $table->timestamp('consent_confirmed_at')->nullable();
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->unsignedSmallInteger('length_minutes')->default(30);
            // Asked for on a call, but it did not fit: a person decides.
            $table->timestamp('requested_starts_at')->nullable();
            $table->unsignedBigInteger('booked_by')->nullable();
        });

        Schema::table('calling_settings', function (Blueprint $table) {
            $table->json('booking')->nullable(); // opening hours, breaks, services, appointment lengths
        });

        Schema::table('teams', function (Blueprint $table) {
            // Set when the owner deleted their account: everything is erased for good after this.
            $table->timestamp('erase_after')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['app_notifications', 'mobile_requests', 'mobile_devices', 'mobile_challenges', 'mobile_refresh_tokens', 'mobile_sessions'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('api_tokens', function (Blueprint $table) {
            $table->dropIndex(['mobile_session_id']);
            $table->dropColumn('mobile_session_id');
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['phone', 'country', 'notification_settings', 'terms_version', 'terms_accepted_at']));
        Schema::table('calls', fn (Blueprint $table) => $table->dropColumn(['handled_at', 'handled_by', 'turn_times', 'waveform']));
        Schema::table('campaigns', fn (Blueprint $table) => $table->dropColumn(['brief', 'setup', 'consent_confirmed_by', 'consent_confirmed_at']));
        Schema::table('appointments', fn (Blueprint $table) => $table->dropColumn(['length_minutes', 'requested_starts_at', 'booked_by']));
        Schema::table('calling_settings', fn (Blueprint $table) => $table->dropColumn('booking'));
        Schema::table('teams', fn (Blueprint $table) => $table->dropColumn('erase_after'));
    }
};

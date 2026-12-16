<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('phone_numbers', function (Blueprint $t) {
            // What the carrier created to reach the voice provider, and which voice provider the number is in.
            $t->string('sip_reference', 191)->nullable();
            $t->string('voice_provider', 40)->nullable();
        });

        // Numbers waiting on the carrier's identity check.
        Schema::create('number_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('telephony_provider', 40);
            $t->string('country', 2);
            $t->string('number_type', 20);
            $t->string('reference', 120)->unique();
            $t->text('verification_url');
            $t->string('status', 30);
            $t->string('e164', 32)->nullable();
            $t->string('note', 300)->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();

            $t->index(['team_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('number_orders');
        Schema::table('phone_numbers', function (Blueprint $t) {
            $t->dropColumn(['sip_reference', 'voice_provider']);
        });
    }
};

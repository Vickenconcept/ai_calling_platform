<?php

use App\Calling\Billing\Trial;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Who has had a free trial, kept after the account is gone. Only a fingerprint of the address is stored.
        Schema::create('trial_claims', function (Blueprint $table) {
            $table->string('email_hash', 64)->primary();
            $table->timestamp('created_at')->nullable();
        });
        DB::table('users')->orderBy('id')->each(fn (object $user) => DB::table('trial_claims')->insertOrIgnore(['email_hash' => Trial::fingerprint($user->email), 'created_at' => now()]));

        Schema::table('phone_numbers', function (Blueprint $table) {
            $table->boolean('answering_paused')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('phone_numbers', fn (Blueprint $table) => $table->dropColumn('answering_paused'));
        Schema::dropIfExists('trial_claims');
    }
};

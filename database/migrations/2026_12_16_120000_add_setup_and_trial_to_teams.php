<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            // Set for new accounts only, so nobody who is already working is sent to the wizard.
            $table->boolean('needs_setup')->default(false);
            $table->json('setup_profile')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->dropColumn(['needs_setup', 'setup_profile', 'trial_ends_at']);
        });
    }
};

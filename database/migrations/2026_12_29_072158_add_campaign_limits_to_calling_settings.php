<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** An account's own campaign limits, set by the admin. Empty means the platform value applies. */
    public function up(): void
    {
        Schema::table('calling_settings', function (Blueprint $t) {
            $t->unsignedInteger('daily_call_limit')->nullable();
            $t->unsignedSmallInteger('max_attempts')->nullable();
            $t->unsignedInteger('retry_interval_minutes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('calling_settings', function (Blueprint $t) {
            $t->dropColumn(['daily_call_limit', 'max_attempts', 'retry_interval_minutes']);
        });
    }
};

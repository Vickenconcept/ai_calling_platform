<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** History, the dashboard and weekly reports read one workspace's calls by date; the reaper scans active calls by age. */
    public function up(): void
    {
        Schema::table('calls', function (Blueprint $table) {
            $table->index(['team_id', 'created_at']);
            $table->index(['status', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::table('calls', function (Blueprint $table) {
            $table->dropIndex(['team_id', 'created_at']);
            $table->dropIndex(['status', 'updated_at']);
        });
    }
};

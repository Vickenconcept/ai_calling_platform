<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weekly_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->date('week_start'); // the Monday it was written, in the workspace's own country
            $table->json('data'); // the figures as they were then
            $table->timestamps();

            $table->unique(['team_id', 'week_start']);
        });

        Schema::table('calling_settings', function (Blueprint $table) {
            $table->boolean('weekly_report_enabled')->default(true);
            $table->boolean('urgent_alerts_enabled')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('calling_settings', fn (Blueprint $table) => $table->dropColumn(['weekly_report_enabled', 'urgent_alerts_enabled']));
        Schema::dropIfExists('weekly_reports');
    }
};

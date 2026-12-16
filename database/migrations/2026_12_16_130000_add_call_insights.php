<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_insights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('call_id')->constrained('calls')->cascadeOnDelete();
            $table->string('kind', 20); // complaint | praise | request | unanswered
            $table->string('topic', 80);
            $table->string('detail', 300);
            $table->text('quote'); // the caller's own words, found in the transcript
            $table->string('severity', 10)->default('low');
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['team_id', 'kind', 'occurred_at']);
        });

        Schema::table('calls', function (Blueprint $table) {
            $table->timestamp('analysed_at')->nullable();
            $table->string('mood', 20)->nullable();
            $table->boolean('urgent')->default(false);
            $table->index(['team_id', 'analysed_at']);
        });

        Schema::table('calling_settings', function (Blueprint $table) {
            $table->boolean('analysis_enabled')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('calling_settings', fn (Blueprint $table) => $table->dropColumn('analysis_enabled'));
        Schema::table('calls', function (Blueprint $table) {
            $table->dropIndex(['team_id', 'analysed_at']);
            $table->dropColumn(['analysed_at', 'mood', 'urgent']);
        });
        Schema::dropIfExists('call_insights');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('call_id')->nullable()->unique()->constrained('calls')->nullOnDelete();
            $table->string('name', 120)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('purpose', 160);
            $table->timestamp('starts_at'); // UTC; midnight in the workspace's country when no time was said
            $table->boolean('has_time')->default(true);
            $table->string('status', 12)->default('booked'); // booked | done | cancelled
            $table->boolean('is_test')->default(false);
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();

            $table->index(['team_id', 'status', 'starts_at']);
        });

        Schema::table('calling_settings', function (Blueprint $table) {
            $table->boolean('appointment_reminders_enabled')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('calling_settings', fn (Blueprint $table) => $table->dropColumn('appointment_reminders_enabled'));
        Schema::dropIfExists('appointments');
    }
};

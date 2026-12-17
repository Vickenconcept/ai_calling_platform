<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_failures', function (Blueprint $table) {
            $table->id();
            $table->string('fingerprint', 40)->unique();
            $table->string('part', 40)->index();
            $table->string('message', 500);
            $table->string('location', 200);
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete(); // the latest one hit
            $table->unsignedInteger('times')->default(1);
            $table->timestamp('last_seen_at')->index();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_failures');
    }
};

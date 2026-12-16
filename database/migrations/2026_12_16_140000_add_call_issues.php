<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the owner did about a recurring point. The counts always come from call_insights.
        Schema::create('call_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('topic', 80);
            $table->string('status', 10)->default('open'); // open | noted | fixed
            $table->timestamp('marked_at')->nullable();
            $table->json('advice')->nullable();
            $table->unsignedInteger('advised_count')->default(0);
            $table->timestamps();

            $table->unique(['team_id', 'kind', 'topic']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_issues');
    }
};

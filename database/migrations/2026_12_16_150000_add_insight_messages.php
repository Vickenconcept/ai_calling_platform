<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insight_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 10); // user | assistant
            $table->text('content');
            $table->json('citations')->nullable(); // ids of the calls the answer rests on
            // Cleared from view, but still counted against the month's questions.
            $table->timestamp('cleared_at')->nullable();
            $table->timestamps();

            $table->index(['team_id', 'user_id', 'id']);
            $table->index(['team_id', 'role', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insight_messages');
    }
};

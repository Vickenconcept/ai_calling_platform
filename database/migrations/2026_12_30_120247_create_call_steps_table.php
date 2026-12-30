<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // When each thing happened to a call. A step is written once and never changed.
        Schema::create('call_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('call_id')->constrained()->cascadeOnDelete();
            $table->string('step', 20);
            $table->string('source', 20)->nullable();
            $table->dateTime('happened_at');

            $table->unique(['call_id', 'step']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_steps');
    }
};

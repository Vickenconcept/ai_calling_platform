<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The platform admin's own conversation about calls. team_id is the workspace the question was
        // about, empty for all of them.
        Schema::create('admin_chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->string('role', 20);
            $table->text('content');
            $table->json('citations')->nullable();
            $table->timestamp('cleared_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'cleared_at', 'id']);
        });

        // Lists of calls across all workspaces, filtered by outcome or number.
        Schema::table('calls', function (Blueprint $table) {
            $table->index(['outcome', 'created_at']);
            $table->index(['to_number', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('calls', function (Blueprint $table) {
            $table->dropIndex(['outcome', 'created_at']);
            $table->dropIndex(['to_number', 'created_at']);
        });
        Schema::dropIfExists('admin_chat_messages');
    }
};

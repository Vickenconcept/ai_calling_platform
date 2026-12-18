<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Device sign-ins stay as they were (no team, 90 days). An API key belongs to one workspace and does not expire. */
    public function up(): void
    {
        Schema::table('api_tokens', function (Blueprint $table) {
            $table->foreignId('team_id')->nullable()->after('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('read_only')->default(false)->after('name');
            $table->string('hint', 8)->nullable()->after('token'); // the last characters, so a key can be told apart
            $table->timestamp('expires_at')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('api_tokens', function (Blueprint $table) {
            $table->dropConstrainedForeignId('team_id');
            $table->dropColumn(['read_only', 'hint']);
        });
    }
};

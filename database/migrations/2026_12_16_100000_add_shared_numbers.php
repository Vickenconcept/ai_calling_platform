<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('phone_numbers', function (Blueprint $table) {
            $table->boolean('shared')->default(false)->index();
        });

        Schema::table('teams', function (Blueprint $table) {
            $table->boolean('own_numbers_enabled')->default(false);
            $table->timestamp('own_numbers_requested_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('phone_numbers', function (Blueprint $table) {
            $table->dropIndex(['shared']);
            $table->dropColumn('shared');
        });

        Schema::table('teams', function (Blueprint $table) {
            $table->dropColumn(['own_numbers_enabled', 'own_numbers_requested_at']);
        });
    }
};

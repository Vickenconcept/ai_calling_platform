<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calling_settings', function (Blueprint $table) {
            // The workspace's home country: only a default for voices, local numbers and time zone.
            $table->string('country', 2)->nullable()->after('mode');
        });
    }

    public function down(): void
    {
        Schema::table('calling_settings', fn (Blueprint $table) => $table->dropColumn('country'));
    }
};

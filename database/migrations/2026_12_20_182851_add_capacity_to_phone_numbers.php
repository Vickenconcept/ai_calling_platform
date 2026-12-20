<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // How many calls this number may carry at once. Empty means the carrier's usual limit.
        Schema::table('phone_numbers', function (Blueprint $table) {
            $table->unsignedSmallInteger('max_concurrent')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('phone_numbers', fn (Blueprint $table) => $table->dropColumn('max_concurrent'));
    }
};

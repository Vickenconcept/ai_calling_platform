<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('phone_numbers', function (Blueprint $t) {
            $t->foreignId('inbound_agent_id')->nullable()->constrained('agents')->nullOnDelete();
        });

        // For an incoming call from_number is still our number and to_number the other person.
        Schema::table('calls', function (Blueprint $t) {
            $t->string('direction', 10)->default('outbound');
        });
    }

    public function down(): void
    {
        Schema::table('calls', fn (Blueprint $t) => $t->dropColumn('direction'));
        Schema::table('phone_numbers', fn (Blueprint $t) => $t->dropConstrainedForeignId('inbound_agent_id'));
    }
};

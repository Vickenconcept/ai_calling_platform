<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kept apart from contact_id: a test call must never change the contact it pretends to ring.
        Schema::table('calls', fn (Blueprint $t) => $t->foreignId('practice_contact_id')->nullable()->constrained('contacts')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('calls', fn (Blueprint $t) => $t->dropConstrainedForeignId('practice_contact_id'));
    }
};

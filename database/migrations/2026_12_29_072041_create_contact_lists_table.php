<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_lists', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->timestamps();

            $t->unique(['team_id', 'name']);
        });

        // One contact can sit in several lists. Deleting a list or a contact only removes the link.
        Schema::create('contact_contact_list', function (Blueprint $t) {
            $t->id();
            $t->foreignId('contact_list_id')->constrained('contact_lists')->cascadeOnDelete();
            $t->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
            $t->timestamps();

            $t->unique(['contact_list_id', 'contact_id']);
            $t->index('contact_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_contact_list');
        Schema::dropIfExists('contact_lists');
    }
};

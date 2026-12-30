<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('description', 160)->nullable();
            $table->unsignedInteger('price_cents'); // a month
            $table->unsignedInteger('credit_cents'); // call credit added each month
            $table->unsignedInteger('price_cents_per_minute')->nullable(); // null: the platform price
            $table->boolean('rollover')->default(false); // unused credit is kept when the month ends
            $table->unsignedInteger('max_agents')->nullable(); // null: no limit
            $table->unsignedInteger('max_concurrent')->nullable(); // null: the platform value
            $table->unsignedInteger('daily_call_limit')->nullable();
            $table->boolean('own_number')->default(false);
            $table->json('features')->nullable(); // extra lines to show, in the admin's words
            $table->boolean('highlighted')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('next_plan_id')->nullable()->constrained('plans')->nullOnDelete();
            $table->string('status', 12)->default('active'); // active | past_due | ended
            // What was agreed when it was bought: later changes to the plan do not touch it.
            $table->unsignedInteger('price_cents');
            $table->unsignedInteger('credit_cents');
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('past_due_since')->nullable();
            $table->string('gateway', 30)->nullable();
            $table->text('card')->nullable(); // encrypted: the gateway's token for the card, never its number
            $table->timestamps();

            $table->index(['status', 'current_period_end']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('purpose', 10)->default('credit')->after('user_id'); // credit | plan | renewal
            $table->foreignId('plan_id')->nullable()->after('purpose')->constrained()->nullOnDelete();
            $table->unsignedInteger('plan_credit_cents')->nullable()->after('plan_id');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plan_id');
            $table->dropColumn(['purpose', 'plan_credit_cents']);
        });
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
    }
};

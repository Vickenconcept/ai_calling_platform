<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each time a failure happened: whose account, who was signed in and what they were doing.
        Schema::create('system_failure_hits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('system_failure_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 160);
            $table->string('subject', 160)->nullable();
            $table->string('message', 500);
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('phone_numbers', function (Blueprint $table) {
            $table->unsignedInteger('setup_cost_cents')->default(0);
            $table->timestamp('rent_paid_until')->nullable()->index();
            $table->timestamp('rent_overdue_since')->nullable();
        });

        Schema::table('usage_entries', function (Blueprint $table) {
            $table->index(['team_id', 'amount_cents']); // the balance, read on every page
        });
        Schema::table('calls', function (Blueprint $table) {
            $table->index(['from_number', 'to_number']); // who we last called, asked as a call comes in
        });

        // Numbers already bought are next charged on their coming monthly date: nothing is charged for the past.
        DB::table('phone_numbers')->where('source', 'managed')->where('monthly_cost_cents', '>', 0)->orderBy('id')->each(function (object $number) {
            $due = Carbon::parse($number->created_at ?? now());
            while ($due->lessThanOrEqualTo(now())) {
                $due = $due->addMonthNoOverflow();
            }
            DB::table('phone_numbers')->where('id', $number->id)->update(['rent_paid_until' => $due]);
        });
    }

    public function down(): void
    {
        Schema::table('calls', fn (Blueprint $table) => $table->dropIndex(['from_number', 'to_number']));
        Schema::table('usage_entries', fn (Blueprint $table) => $table->dropIndex(['team_id', 'amount_cents']));
        Schema::table('phone_numbers', function (Blueprint $table) {
            $table->dropIndex(['rent_paid_until']);
            $table->dropColumn(['setup_cost_cents', 'rent_paid_until', 'rent_overdue_since']);
        });
        Schema::dropIfExists('system_failure_hits');
    }
};

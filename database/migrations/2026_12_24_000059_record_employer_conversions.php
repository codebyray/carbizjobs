<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversion_visits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->dateTime('created_at')->index();
            foreach (['pricing', 'guest', 'annual', 'compare', 'free', 'paid', 'registration', 'registered'] as $step) {
                $table->dateTime($step.'_at')->nullable();
            }
        });

        Schema::table('job_listings', function (Blueprint $table) {
            $table->timestamp('first_submitted_at')->nullable();
        });
        DB::table('job_listings')->whereNotNull('submitted_at')->update(['first_submitted_at' => DB::raw('submitted_at')]);
        DB::table('job_listings')->whereNotNull('first_published_at')
            ->where(fn ($q) => $q->whereNull('first_submitted_at')->orWhereColumn('first_submitted_at', '>', 'first_published_at'))
            ->update(['first_submitted_at' => DB::raw('first_published_at')]);

        Schema::create('plan_renewals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_billing_id')->constrained()->cascadeOnDelete();
            $table->dateTime('due_at')->index();
            $table->dateTime('renewed_at')->nullable();
            $table->unique(['plan_billing_id', 'due_at']);
        });
        // Open paid terms supply the next renewal boundary. Earlier renewals are unknown.
        DB::table('plan_renewals')->insertUsing(['plan_billing_id', 'due_at'],
            DB::table('plan_billings')->whereNull('closed_at')->where('paid_until', '>', now())->select('id', 'paid_until'));

        Schema::create('plan_cancellations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_billing_id')->constrained()->cascadeOnDelete();
            $table->dateTime('created_at')->index();
            $table->dateTime('cancel_at');
            $table->string('reason', 24)->nullable();
            $table->dateTime('resumed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_cancellations');
        Schema::dropIfExists('plan_renewals');
        Schema::table('job_listings', fn (Blueprint $table) => $table->dropColumn('first_submitted_at'));
        Schema::dropIfExists('conversion_visits');
    }
};

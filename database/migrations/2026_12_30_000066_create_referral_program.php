<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referral_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employer_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('scope', 64)->unique();
            $table->string('role', 16);
            $table->string('code', 40)->unique();
            $table->unsignedBigInteger('visits')->default(0);
            $table->timestamps();
        });

        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referral_link_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('employer_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('status', 16)->index();
            $table->string('reason', 80)->nullable();
            $table->string('reward_type', 16)->nullable();
            $table->dateTime('qualified_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();
            $table->index(['referral_link_id', 'status', 'qualified_at'], 'referral_monthly_rewards');
        });

        Schema::table('early_access_invitations', function (Blueprint $table) {
            $table->foreignId('referral_link_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('job_orders', function (Blueprint $table) {
            $table->foreignId('referral_id')->nullable()->unique()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('referrals')->where('status', 'rewarded')->exists()) {
            throw new RuntimeException('Cannot remove the referral ledger while rewards exist.');
        }

        Schema::table('job_orders', function (Blueprint $table) {
            $table->dropForeign(['referral_id']);
            $table->dropUnique(['referral_id']);
            $table->dropColumn('referral_id');
        });
        Schema::table('early_access_invitations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('referral_link_id');
        });
        Schema::dropIfExists('referrals');
        Schema::dropIfExists('referral_links');
    }
};

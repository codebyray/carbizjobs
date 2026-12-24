<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_orders', function (Blueprint $table) {
            $table->foreignId('credit_employer_id')->nullable()->constrained('employers')->nullOnDelete();
            $table->date('credit_month')->nullable();
            $table->unsignedInteger('credit_number')->nullable();
            $table->string('credit_plan', 60)->nullable();
            $table->string('credit_title')->nullable();
            $table->unique(['credit_employer_id', 'credit_month', 'type', 'credit_number'], 'promotion_credit_use');
        });
    }

    public function down(): void
    {
        if (DB::table('job_orders')->whereNotNull('credit_month')->exists()) {
            throw new RuntimeException('Cannot remove the credit ledger while redeemed promotions exist.');
        }

        Schema::table('job_orders', function (Blueprint $table) {
            $table->dropForeign(['credit_employer_id']);
            $table->dropUnique('promotion_credit_use');
            $table->dropColumn(['credit_employer_id', 'credit_month', 'credit_number', 'credit_plan', 'credit_title']);
        });
    }
};

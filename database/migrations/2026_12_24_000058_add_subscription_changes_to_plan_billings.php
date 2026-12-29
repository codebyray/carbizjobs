<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_billings', function (Blueprint $table) {
            // Stripe checkout metadata keeps the original plan, even after a switch.
            $table->unsignedBigInteger('checkout_plan_id')->nullable();
            $table->json('pending_change')->nullable();
            $table->dateTime('payment_failed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('plan_billings', fn (Blueprint $table) => $table->dropColumn(['checkout_plan_id', 'pending_change', 'payment_failed_at']));
    }
};

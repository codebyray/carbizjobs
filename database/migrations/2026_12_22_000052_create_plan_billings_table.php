<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_billings', function (Blueprint $table) {
            $table->id();
            $table->uuid('reference')->unique();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->constrained()->restrictOnDelete();
            $table->string('plan_name', 60);
            $table->string('interval', 8);
            $table->unsignedInteger('amount_cents');
            $table->boolean('live');
            $table->string('status', 32)->default('checkout');
            $table->string('checkout_id')->nullable()->unique();
            $table->dateTime('checkout_expires_at');
            $table->string('customer_id')->nullable()->index();
            $table->string('subscription_id')->nullable()->unique();
            $table->string('price_id')->nullable();
            $table->dateTime('paid_until')->nullable();
            $table->dateTime('cancel_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->dateTime('synced_at')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
            $table->index(['employer_id', 'closed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_billings');
    }
};

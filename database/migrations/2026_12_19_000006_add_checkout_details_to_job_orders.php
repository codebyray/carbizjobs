<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_orders', function (Blueprint $table) {
            $table->uuid('reference')->nullable()->unique();
            $table->timestamp('checkout_expires_at')->nullable();
            $table->timestamp('listing_published_at')->nullable();
            $table->unsignedSmallInteger('duration_days')->nullable();
            $table->unsignedInteger('refunded_cents')->default(0);
            $table->string('review_reason')->nullable();
            $table->index(['job_listing_id', 'paid_at', 'cancelled_at']);
        });
    }

    public function down(): void
    {
        Schema::table('job_orders', function (Blueprint $table) {
            $table->dropUnique(['reference']);
            $table->dropIndex(['job_listing_id', 'paid_at', 'cancelled_at']);
            $table->dropColumn(['reference', 'checkout_expires_at', 'listing_published_at', 'duration_days', 'refunded_cents', 'review_reason']);
        });
    }
};

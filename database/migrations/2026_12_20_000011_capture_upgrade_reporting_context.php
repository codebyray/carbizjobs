<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_orders', function (Blueprint $table) {
            $table->timestamp('listing_ends_at')->nullable();
            $table->string('listing_link_type', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('job_orders', fn (Blueprint $table) => $table->dropColumn(['listing_ends_at', 'listing_link_type']));
    }
};

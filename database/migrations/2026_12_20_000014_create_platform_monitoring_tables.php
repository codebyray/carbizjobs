<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_signals', function (Blueprint $table) {
            $table->string('name', 100)->primary();
            $table->timestamp('first_seen_at');
            $table->timestamp('seen_at');
            $table->boolean('successful');
        });
        Schema::create('expired_listing_terms', function (Blueprint $table) {
            $table->unsignedBigInteger('listing_id');
            $table->timestamp('expired_at');
            $table->primary(['expired_at', 'listing_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expired_listing_terms');
        Schema::dropIfExists('platform_signals');
    }
};

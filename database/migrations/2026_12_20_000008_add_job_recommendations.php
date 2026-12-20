<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('recommendation_preferences')->nullable();
            $table->text('recommendation_searches')->nullable();
        });

        Schema::create('dismissed_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_listing_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('external_job_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unique(['user_id', 'job_listing_id']);
            $table->unique(['user_id', 'external_job_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dismissed_jobs');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['recommendation_preferences', 'recommendation_searches']);
        });
    }
};

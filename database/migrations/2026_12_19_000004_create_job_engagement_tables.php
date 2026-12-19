<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_clicks', function (Blueprint $table) {
            $table->id();
            $this->target($table);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('visitor_id')->nullable();
            $table->string('referrer_host')->nullable();
            $table->string('utm_source')->nullable();
            $table->string('utm_medium')->nullable();
            $table->string('utm_campaign')->nullable();
            $table->string('utm_term')->nullable();
            $table->string('utm_content')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['job_listing_id', 'created_at']);
            $table->index(['external_job_id', 'created_at']);
        });

        Schema::create('saved_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $this->target($table);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'job_listing_id']);
            $table->unique(['user_id', 'external_job_id']);
        });

        Schema::create('job_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->json('filters');
            $table->string('frequency', 20)->default('weekly');
            $table->boolean('is_enabled')->default(true);
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();
            $table->index(['is_enabled', 'frequency', 'last_sent_at']);
        });
    }

    private function target(Blueprint $table): void
    {
        $table->foreignId('job_listing_id')->nullable()->constrained()->cascadeOnDelete();
        $table->foreignId('external_job_id')->nullable()->constrained()->cascadeOnDelete();
    }

    public function down(): void
    {
        Schema::dropIfExists('job_alerts');
        Schema::dropIfExists('saved_jobs');
        Schema::dropIfExists('job_clicks');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employer_feeds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('format', 8);
            $table->text('url');
            $table->string('application_host');
            $table->string('status', 16)->default('pending')->index();
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('failing_since')->nullable();
            $table->timestamps();
        });

        Schema::create('employer_feed_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_feed_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->string('trigger', 16);
            $table->timestamp('started_at');
            $table->timestamp('finished_at');
            $table->unsignedInteger('added')->default(0);
            $table->unsignedInteger('changed')->default(0);
            $table->unsignedInteger('closed')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->unsignedInteger('unchanged')->default(0);
            $table->text('error')->nullable();
            $table->index(['employer_feed_id', 'id']);
        });

        Schema::table('job_listings', function (Blueprint $table) {
            $table->foreignId('employer_feed_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('feed_job_id', 180)->nullable();
            $table->timestamp('feed_deadline')->nullable();
            $table->timestamp('feed_term_ends_at')->nullable();
            $table->unique(['employer_feed_id', 'feed_job_id']);
        });
    }

    public function down(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->dropForeign(['employer_feed_id']);
            $table->dropUnique(['employer_feed_id', 'feed_job_id']);
            $table->dropColumn(['employer_feed_id', 'feed_job_id', 'feed_deadline', 'feed_term_ends_at']);
        });
        Schema::dropIfExists('employer_feed_runs');
        Schema::dropIfExists('employer_feeds');
    }
};

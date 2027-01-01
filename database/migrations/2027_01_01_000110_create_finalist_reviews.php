<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finalists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('candidate_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('job_listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_submission_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('pipeline_entry_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('status', 16)->default('review');
            $table->unsignedInteger('round')->default(1);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->unique(['owner_id', 'job_listing_id', 'candidate_id'], 'finalist_position_person');
        });

        Schema::create('finalist_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('finalist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('round');
            $table->date('due_on');
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->string('recommendation', 16)->nullable();
            $table->text('feedback')->nullable();
            $table->timestamps();
            $table->index(['reminded_at', 'submitted_at', 'cancelled_at', 'due_on'], 'finalist_reminders');
            $table->index(['reviewer_id', 'finalist_id', 'round']);
        });

        Schema::create('finalist_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('finalist_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('round');
            $table->string('status', 16);
            $table->text('reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finalist_decisions');
        Schema::dropIfExists('finalist_reviews');
        Schema::dropIfExists('finalists');
    }
};

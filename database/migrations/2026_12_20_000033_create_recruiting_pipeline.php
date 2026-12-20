<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pipeline_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $table->string('stage', 24);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->unique(['user_id', 'job_listing_id', 'candidate_profile_id'], 'pipeline_position_candidate');
            $table->index(['user_id', 'stage', 'updated_at']);
        });

        Schema::create('pipeline_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pipeline_entry_id')->constrained()->cascadeOnDelete();
            $table->string('previous_stage', 24)->nullable();
            $table->string('stage', 24)->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['pipeline_entry_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pipeline_activities');
        Schema::dropIfExists('pipeline_entries');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_invitation_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 60);
            $table->text('message');
            $table->timestamps();
            $table->unique(['sender_id', 'name']);
        });

        Schema::create('job_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_listing_id')->constrained()->cascadeOnDelete();
            $table->timestamp('listing_published_at');
            $table->timestamp('valid_until');
            $table->text('message');
            $table->string('status', 16)->default('pending');
            $table->timestamp('responded_at')->nullable();
            $table->foreignId('application_submission_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['job_listing_id', 'candidate_profile_id']);
            $table->index(['sender_id', 'created_at']);
            $table->index(['candidate_profile_id', 'sender_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_invitations');
        Schema::dropIfExists('job_invitation_templates');
    }
};

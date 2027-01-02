<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candidate_interests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_listing_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamp('listing_published_at')->nullable();
            $table->string('company_name');
            $table->string('job_title')->nullable();
            $table->text('introduction')->nullable();
            $table->foreignId('candidate_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('highlight_portfolio')->default(false);
            $table->timestamp('community_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('invited_job_id')->nullable()->constrained('job_listings')->nullOnDelete();
            $table->timestamp('invited_publication')->nullable();
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['owner_id', 'closed_at', 'withdrawn_at']);
            $table->index(['user_id', 'employer_id', 'job_listing_id']);
            $table->index(['owner_id', 'invited_at']);
        });
        Schema::table('event_invitations', function (Blueprint $table) {
            $table->foreignId('candidate_interest_id')->nullable()->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('event_invitations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('candidate_interest_id');
        });
        Schema::dropIfExists('candidate_interests');
    }
};

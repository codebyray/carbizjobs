<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_invitations', function (Blueprint $table) {
            $table->string('sourcing_channel', 24)->nullable();
            $table->foreignId('talent_pool_id')->nullable()->constrained()->nullOnDelete();
            $table->index(['employer_id', 'sender_id', 'created_at'], 'invitation_cohort');
        });
        Schema::table('contact_requests', function (Blueprint $table) {
            $table->string('sourcing_channel', 24)->nullable();
        });
        Schema::create('candidate_suggestion_days', function (Blueprint $table) {
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $table->date('shown_on');
            foreach (['viewed', 'saved', 'pooled', 'contacted', 'invited'] as $action) {
                $table->boolean($action)->default(false);
            }
            $table->primary(['owner_id', 'employer_id', 'shown_on', 'job_listing_id', 'candidate_profile_id'], 'suggestion_day');
            $table->index('shown_on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_suggestion_days');
        Schema::table('contact_requests', fn (Blueprint $table) => $table->dropColumn('sourcing_channel'));
        Schema::table('job_invitations', function (Blueprint $table) {
            $table->dropIndex('invitation_cohort');
            $table->dropConstrainedForeignId('talent_pool_id');
            $table->dropColumn('sourcing_channel');
        });
    }
};

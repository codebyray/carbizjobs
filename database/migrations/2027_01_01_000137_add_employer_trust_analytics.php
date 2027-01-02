<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_events', function (Blueprint $table) {
            // Null means unknown or outside the signed-in candidate cohort.
            $table->boolean('candidate_verified_business')->nullable();
        });
        Schema::table('employer_verifications', function (Blueprint $table) {
            $table->index('submitted_at');
            $table->index('reviewed_at');
        });
    }

    public function down(): void
    {
        Schema::table('employer_verifications', function (Blueprint $table) {
            $table->dropIndex(['submitted_at']);
            $table->dropIndex(['reviewed_at']);
        });
        Schema::table('listing_events', fn (Blueprint $table) => $table->dropColumn('candidate_verified_business'));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidate_searches', function (Blueprint $table) {
            $table->string('frequency', 12)->default('off');
            $table->dateTime('next_check_at')->nullable()->index();
        });

        Schema::create('candidate_search_matches', function (Blueprint $table) {
            $table->foreignId('candidate_search_id')->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $table->char('fingerprint', 64);
            $table->uuid('batch')->nullable();
            $table->primary(['candidate_search_id', 'candidate_profile_id'], 'search_match_primary');
            $table->index(['candidate_search_id', 'batch']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_search_matches');
        Schema::table('candidate_searches', function (Blueprint $table) {
            $table->dropIndex(['next_check_at']);
            $table->dropColumn(['frequency', 'next_check_at']);
        });
    }
};

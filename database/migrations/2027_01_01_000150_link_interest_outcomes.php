<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidate_interests', function (Blueprint $table) {
            $table->foreignId('application_submission_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->index(['owner_id', 'employer_id', 'created_at']);
        });
        Schema::table('employer_questions', function (Blueprint $table) {
            $table->index(['owner_id', 'employer_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('employer_questions', function (Blueprint $table) {
            $table->dropIndex(['owner_id', 'employer_id', 'created_at']);
        });
        Schema::table('candidate_interests', function (Blueprint $table) {
            $table->dropIndex(['owner_id', 'employer_id', 'created_at']);
            $table->dropForeign(['application_submission_id']);
            $table->dropUnique(['application_submission_id']);
            $table->dropColumn('application_submission_id');
        });
    }
};

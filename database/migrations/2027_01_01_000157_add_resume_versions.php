<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Keep a supporting index for the existing owner foreign key on MySQL.
        Schema::table('resume_drafts', function (Blueprint $table) {
            $table->index(['user_id', 'updated_at']);
            $table->text('label')->nullable();
        });
        Schema::table('resume_drafts', fn (Blueprint $table) => $table->dropUnique(['user_id']));

        Schema::table('candidate_resumes', function (Blueprint $table) {
            $table->foreignId('resume_draft_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->uuid('draft_revision')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('resume_drafts')->groupBy('user_id')->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('Resolve multiple resume versions per candidate before rolling back.');
        }

        Schema::table('candidate_resumes', fn (Blueprint $table) => $table->dropForeign(['resume_draft_id']));
        Schema::table('candidate_resumes', fn (Blueprint $table) => $table->dropUnique(['resume_draft_id']));
        Schema::table('candidate_resumes', function (Blueprint $table) {
            $table->dropColumn(['resume_draft_id', 'draft_revision']);
        });
        Schema::table('resume_drafts', function (Blueprint $table) {
            $table->unique('user_id');
            $table->dropIndex(['user_id', 'updated_at']);
            $table->dropColumn('label');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('application_submissions', function (Blueprint $table) {
            $table->boolean('share_with_recruiter')->default(false);
        });
        Schema::table('pipeline_entries', function (Blueprint $table) {
            $table->unsignedBigInteger('candidate_profile_id')->nullable()->change();
            $table->foreignId('application_submission_id')->nullable()->unique()
                ->constrained('application_submissions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('pipeline_entries')->whereNotNull('application_submission_id')->exists()) {
            throw new RuntimeException('Preserve and unlink application pipeline cards before reverting applicant management.');
        }
        Schema::table('pipeline_entries', function (Blueprint $table) {
            $table->dropUnique(['application_submission_id']);
            $table->dropConstrainedForeignId('application_submission_id');
            $table->unsignedBigInteger('candidate_profile_id')->nullable(false)->change();
        });
        Schema::table('application_submissions', fn (Blueprint $table) => $table->dropColumn('share_with_recruiter'));
    }
};

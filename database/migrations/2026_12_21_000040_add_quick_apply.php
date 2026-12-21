<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->json('application_questions')->nullable();
        });
        Schema::table('application_submissions', function (Blueprint $table) {
            // Encrypted text may include a Word preview alongside the application.
            $table->mediumText('applicant')->change();
        });
    }

    public function down(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->dropColumn('application_questions');
        });

        // Keep the wider column to avoid truncating existing encrypted receipts.
    }
};

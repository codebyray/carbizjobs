<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_applications', function (Blueprint $table) {
            $table->foreignId('application_submission_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('priority', 10)->default('normal');
            $table->text('private_company')->nullable();
        });
    }

    public function down(): void
    {
        DB::table('job_applications')->where('status', 'hired')->update(['status' => 'archived']);
        Schema::table('job_applications', function (Blueprint $table) {
            $table->dropForeign(['application_submission_id']);
            $table->dropUnique(['application_submission_id']);
            $table->dropColumn(['application_submission_id', 'priority', 'private_company']);
        });
    }
};

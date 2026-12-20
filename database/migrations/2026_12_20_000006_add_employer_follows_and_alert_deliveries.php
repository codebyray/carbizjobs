<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_alerts', function (Blueprint $table) {
            $table->foreignId('employer_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unique(['user_id', 'employer_id']);
        });

        Schema::create('job_alert_deliveries', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_listing_id')->constrained()->cascadeOnDelete();
            $table->timestamp('published_at');
            $table->string('channel', 8);
            $table->primary(['user_id', 'job_listing_id', 'published_at', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_alert_deliveries');
        // A follow must never become an unfiltered saved search after rollback.
        DB::table('job_alerts')->whereNotNull('employer_id')->delete();
        Schema::table('job_alerts', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'employer_id']);
            $table->dropConstrainedForeignId('employer_id');
        });
    }
};

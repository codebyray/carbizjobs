<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('distribution_days', function (Blueprint $table) {
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->date('active_on')->index();
            $table->string('channel', 24);
            $table->unsignedBigInteger('total');
            $table->unique(['employer_id', 'owner_id', 'active_on', 'channel'], 'distribution_daily_channel');
        });

        // Keep the application source separate from visitor identifiers and the private application payload.
        Schema::create('application_origins', function (Blueprint $table) {
            $table->foreignId('application_submission_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('source', 24);
            $table->foreignId('job_campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->string('share_channel', 16)->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_origins');
        Schema::dropIfExists('distribution_days');
    }
};

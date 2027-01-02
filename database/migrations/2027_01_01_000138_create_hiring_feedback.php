<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A receipt can prevent repeat submissions without pointing to an answer.
        Schema::create('hiring_feedback_receipts', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_listing_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'job_listing_id']);
        });

        Schema::create('hiring_feedback', function (Blueprint $table) {
            // No candidate, application, job, interview, receipt, exact submission time or ordered ID.
            $table->uuid('id')->primary();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->unsignedTinyInteger('overall');
            $table->unsignedTinyInteger('communication');
            $table->unsignedTinyInteger('professionalism');
            $table->unsignedTinyInteger('accuracy')->nullable();
            $table->unsignedTinyInteger('interview')->nullable();
            $table->json('improvements');
            $table->unsignedTinyInteger('consent_version');
            $table->index(['employer_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hiring_feedback');
        Schema::dropIfExists('hiring_feedback_receipts');
    }
};

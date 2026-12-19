<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderation_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_listing_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('previous_status', 24);
            $table->string('status', 24);
            $table->text('notes')->nullable();
            $table->timestamp('created_at');
            $table->index(['employer_id', 'job_listing_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_reviews');
    }
};

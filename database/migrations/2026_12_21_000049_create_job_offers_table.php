<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('candidate_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_submission_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('contact_request_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->longText('terms');
            $table->string('status', 16)->default('pending');
            $table->dateTime('expires_at');
            $table->dateTime('resolved_at')->nullable();
            $table->dateTime('superseded_at')->nullable();
            $table->timestamps();
            $table->unique(['owner_id', 'candidate_id', 'job_listing_id', 'revision'], 'offer_version');
            $table->index(['candidate_id', 'superseded_at', 'expires_at'], 'received_offers');
            $table->index(['owner_id', 'superseded_at', 'expires_at'], 'sent_offers');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_offers');
    }
};

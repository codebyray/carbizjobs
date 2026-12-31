<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certification_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidate_certification_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('submitted_revision');
            $table->string('status', 24)->default('pending');
            $table->unsignedSmallInteger('consent_version');
            $table->timestamp('consented_at');
            $table->char('evidence_digest', 64);
            $table->timestamps();
            $table->unique(['candidate_certification_id', 'submitted_revision'], 'certification_review_revision');
            $table->index(['status', 'consented_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certification_reviews');
    }
};

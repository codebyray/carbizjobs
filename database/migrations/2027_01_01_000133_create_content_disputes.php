<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_disputes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('endorser_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('profile_report_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('skill_endorsement_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 16);
            $table->string('target', 96);
            $table->string('status', 16)->default('open');
            $table->unsignedInteger('version')->default(1);
            $table->text('label');
            $table->longText('history');
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['requester_id', 'target']);
            $table->index(['status', 'kind', 'id']);
            $table->index(['profile_report_id', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_disputes');
    }
};

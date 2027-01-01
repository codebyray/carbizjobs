<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profile_reports', function (Blueprint $table) {
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('hidden_at')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->index(['candidate_profile_id', 'portfolio_project_id', 'reviewed_at'], 'profile_moderation_target');
        });

        Schema::create('profile_moderation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 24);
            $table->unsignedInteger('revision')->nullable();
            $table->text('message')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_moderation_events');
        Schema::table('profile_reports', function (Blueprint $table) {
            $table->dropIndex('profile_moderation_target');
            $table->dropColumn(['version', 'hidden_at', 'requested_at', 'submitted_at']);
        });
    }
};

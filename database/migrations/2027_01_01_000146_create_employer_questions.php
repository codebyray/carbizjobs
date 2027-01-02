<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employer_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('candidate_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('job_listing_id')->nullable()->constrained()->nullOnDelete();
            $table->string('topic', 24);
            $table->text('shared_name')->nullable();
            $table->timestamp('first_answered_at')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('blocked_by')->nullable()->constrained('users')->cascadeOnDelete();
            $table->boolean('candidate_archived')->default(false);
            $table->boolean('employer_archived')->default(false);
            $table->timestamps();
            $table->index(['candidate_id', 'owner_id', 'blocked_by']);
            $table->index(['owner_id', 'closed_at', 'updated_at']);
        });

        Schema::table('private_messages', function (Blueprint $table) {
            $table->foreignId('contact_request_id')->nullable()->change();
            $table->foreignId('employer_question_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unique(['employer_question_id', 'sender_id', 'client_id'], 'question_submission');
            $table->index(['employer_question_id', 'id']);
        });
    }

    public function down(): void
    {
        DB::table('private_messages')->whereNotNull('employer_question_id')->delete();
        Schema::table('private_messages', function (Blueprint $table) {
            $table->dropUnique('question_submission');
            $table->dropIndex(['employer_question_id', 'id']);
            $table->dropConstrainedForeignId('employer_question_id');
        });
        Schema::dropIfExists('employer_questions');
        Schema::table('private_messages', function (Blueprint $table) {
            $table->foreignId('contact_request_id')->nullable(false)->change();
        });
    }
};

<?php

use Database\Seeders\InterviewQuestionLibrary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interview_questions', function (Blueprint $table) {
            $table->id();
            $table->string('role')->nullable();
            $table->string('topic', 24);
            $table->text('title');
            $table->text('guidance');
            $table->boolean('published')->default(false);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['published', 'topic', 'role']);
        });
        $now = now();
        $questions = [];
        foreach (InterviewQuestionLibrary::initial() as [$role, $topic, $title, $guidance]) {
            $questions[] = compact('role', 'topic', 'title', 'guidance') + [
                'published' => true, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('interview_questions')->insert($questions);

        Schema::create('interview_practices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('interview_id')->nullable()->constrained()->nullOnDelete();
            $table->string('role_name');
            $table->string('topic', 24)->nullable();
            $table->json('questions');
            $table->mediumText('responses');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interview_practices');
        Schema::dropIfExists('interview_questions');
    }
};

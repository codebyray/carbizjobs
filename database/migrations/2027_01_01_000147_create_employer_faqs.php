<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employer_faqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('site', 40);
            $table->string('topic', 24);
            $table->string('question', 200);
            $table->text('answer');
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['employer_id', 'owner_id', 'published_at']);
        });

        Schema::create('employer_faq_votes', function (Blueprint $table) {
            $table->foreignId('employer_faq_id')->constrained()->cascadeOnDelete();
            $table->char('voter', 64);
            $table->boolean('helpful');
            $table->timestamps();
            $table->primary(['employer_faq_id', 'voter']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employer_faq_votes');
        Schema::dropIfExists('employer_faqs');
    }
};

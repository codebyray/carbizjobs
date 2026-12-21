<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candidate_resumes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('label');
            $table->text('filename');
            $table->string('path')->unique();
            $table->string('format', 4);
            $table->unsignedInteger('size');
            $table->mediumText('preview_text')->nullable();
            $table->timestamp('uploaded_at');
            // Non-default files use NULL so the database can enforce one default per owner.
            $table->boolean('is_default')->nullable();
            $table->unique(['user_id', 'is_default']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_resumes');
    }
};

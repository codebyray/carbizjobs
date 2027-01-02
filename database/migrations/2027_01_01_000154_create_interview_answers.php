<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interview_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('role')->nullable();
            $table->string('competency', 40);
            $table->text('title');
            $table->mediumText('details');
            $table->foreignId('portfolio_project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('candidate_certification_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['user_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interview_answers');
    }
};

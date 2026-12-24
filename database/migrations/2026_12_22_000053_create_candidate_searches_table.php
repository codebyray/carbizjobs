<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candidate_searches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->text('filters');
            $table->timestamps();
            $table->unique(['user_id', 'employer_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_searches');
    }
};

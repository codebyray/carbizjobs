<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employer_shortlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('name');
            $table->timestamps();
        });
        Schema::create('saved_employers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'employer_id']);
        });
        Schema::create('employer_shortlist_members', function (Blueprint $table) {
            $table->foreignId('employer_shortlist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('saved_employer_id')->constrained()->cascadeOnDelete();
            $table->primary(['employer_shortlist_id', 'saved_employer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employer_shortlist_members');
        Schema::dropIfExists('saved_employers');
        Schema::dropIfExists('employer_shortlists');
    }
};

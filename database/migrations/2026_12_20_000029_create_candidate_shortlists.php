<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $table->text('note')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->unique(['user_id', 'candidate_profile_id']);
        });

        Schema::create('candidate_shortlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('name_key', 100);
            $table->timestamps();
            $table->unique(['user_id', 'name_key']);
        });

        Schema::create('candidate_shortlist_members', function (Blueprint $table) {
            $table->foreignId('candidate_shortlist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('saved_candidate_id')->constrained()->cascadeOnDelete();
            $table->primary(['candidate_shortlist_id', 'saved_candidate_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_shortlist_members');
        Schema::dropIfExists('candidate_shortlists');
        Schema::dropIfExists('saved_candidates');
    }
};

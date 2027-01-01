<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_pools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('name_key', 60);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->unique(['employer_id', 'owner_id', 'name_key']);
        });

        Schema::create('talent_pool_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('talent_pool_id')->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('candidate_profile_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('application_submission_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('tags');
            $table->text('note')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->unique(['talent_pool_id', 'candidate_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_pool_entries');
        Schema::dropIfExists('talent_pools');
    }
};

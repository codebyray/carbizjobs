<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candidate_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('handle', 32)->unique();
            $table->string('display_name', 80);
            $table->string('headline', 120)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('state_code', 2)->nullable()->index();
            $table->string('availability', 20)->nullable();
            $table->string('workplace', 20)->nullable();
            foreach (['intro', 'skills', 'specialties', 'credentials', 'training', 'target_roles', 'dream_job', 'interests', 'project', 'website'] as $column) {
                $table->text($column)->nullable();
            }
            $table->mediumText('experience')->nullable();
            $table->string('photo')->nullable();
            $table->string('visibility', 16)->default('private');
            $table->boolean('discoverable')->default(false);
            $table->boolean('indexable')->default(false);
            $table->index(['discoverable', 'visibility']);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_profiles');
    }
};

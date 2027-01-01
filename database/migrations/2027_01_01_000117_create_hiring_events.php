<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hiring_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 120);
            $table->string('slug', 160);
            $table->text('description');
            $table->string('format', 12);
            $table->string('venue', 120)->nullable();
            $table->string('address', 180)->nullable();
            $table->string('zip_code', 5)->nullable();
            $table->string('city')->nullable();
            $table->string('state_code', 2)->nullable();
            $table->text('instructions');
            $table->string('timezone', 64);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedInteger('capacity')->nullable();
            $table->dateTime('registration_closes_at')->nullable();
            $table->text('registration_url')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['employer_id', 'starts_at']);
            $table->index(['owner_id', 'ends_at']);
            $table->index(['cancelled_at', 'ends_at']);
        });

        Schema::create('hiring_event_job_listing', function (Blueprint $table) {
            $table->foreignId('hiring_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_listing_id')->constrained()->cascadeOnDelete();
            $table->primary(['hiring_event_id', 'job_listing_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hiring_event_job_listing');
        Schema::dropIfExists('hiring_events');
    }
};

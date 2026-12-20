<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pipeline_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('contact_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_listing_id')->constrained()->cascadeOnDelete();
            $table->string('status', 16);
            $table->string('timezone', 64);
            $table->unsignedSmallInteger('duration');
            $table->string('format', 16);
            $table->text('location');
            $table->json('slots');
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('active_until');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['pipeline_entry_id', 'active_until']);
            $table->index(['contact_request_id', 'active_until']);
            $table->index(['starts_at', 'active_until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interviews');
    }
};

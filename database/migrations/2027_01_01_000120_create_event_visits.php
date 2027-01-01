<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hiring_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_registration_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->uuid('walk_in_key')->nullable()->unique();
            $table->text('guest_name')->nullable();
            $table->text('guest_email')->nullable();
            $table->timestamp('consented_at')->nullable();
            $table->boolean('from_waitlist')->default(false);
            $table->timestamp('checked_in_at')->nullable();
            $table->string('interview', 16)->nullable();
            $table->timestamp('interviewed_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('pipeline_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->date('follow_up_on')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['hiring_event_id', 'checked_in_at']);
            $table->index(['reminded_at', 'completed_at', 'follow_up_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_visits');
    }
};

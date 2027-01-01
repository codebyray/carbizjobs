<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hiring_events', function (Blueprint $table) {
            $table->boolean('accept_rsvps')->default(false);
        });
        Schema::create('event_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hiring_event_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unique(['hiring_event_id', 'starts_at']);
        });
        Schema::create('event_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hiring_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('slot_id')->nullable()->unique()->constrained('event_slots')->nullOnDelete();
            $table->string('status', 12);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['hiring_event_id', 'user_id']);
            $table->index(['hiring_event_id', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_registrations');
        Schema::dropIfExists('event_slots');
        Schema::table('hiring_events', fn (Blueprint $table) => $table->dropColumn('accept_rsvps'));
    }
};

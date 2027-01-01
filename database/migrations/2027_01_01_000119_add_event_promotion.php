<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hiring_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_request_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('general_application_id')->nullable()->constrained()->cascadeOnDelete();
            $table->text('message')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamps();
            $table->unique(['hiring_event_id', 'user_id']);
            $table->index(['sender_id', 'created_at']);
        });
        Schema::create('event_share_totals', function (Blueprint $table) {
            $table->foreignId('hiring_event_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 16);
            $table->unsignedBigInteger('visits')->default(0);
            $table->primary(['hiring_event_id', 'channel']);
        });
        Schema::table('event_registrations', function (Blueprint $table) {
            $table->string('source', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('event_registrations', fn (Blueprint $table) => $table->dropColumn('source'));
        Schema::dropIfExists('event_share_totals');
        Schema::dropIfExists('event_invitations');
    }
};

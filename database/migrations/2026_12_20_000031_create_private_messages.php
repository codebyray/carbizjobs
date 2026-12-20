<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_requests', function (Blueprint $table) {
            $table->boolean('candidate_archived')->default(false);
            $table->boolean('employer_archived')->default(false);
        });
        Schema::create('private_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('client_id');
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['contact_request_id', 'sender_id', 'client_id'], 'private_message_submission');
            $table->index(['contact_request_id', 'id']);
            $table->index(['recipient_id', 'read_at', 'contact_request_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('private_messages');
        Schema::table('contact_requests', fn (Blueprint $table) => $table->dropColumn(['candidate_archived', 'employer_archived']));
    }
};

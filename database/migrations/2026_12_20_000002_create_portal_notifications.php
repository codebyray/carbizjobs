<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('notification_preferences')->nullable();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->string('notifiable_type');
            $table->foreignId('notifiable_id')->constrained('users')->cascadeOnDelete();
            $table->string('topic', 40)->nullable();
            $table->char('event_key', 64)->nullable()->unique();
            $table->boolean('inbox')->default(true);
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->string('mail_status', 16)->nullable();
            $table->timestamps();
            $table->index(['notifiable_id', 'inbox', 'read_at', 'created_at']);
            $table->index(['mail_status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('notification_preferences'));
    }
};

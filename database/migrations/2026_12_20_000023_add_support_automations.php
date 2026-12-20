<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_automation_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('reminders')->default(true);
            $table->unsignedSmallInteger('reminder_days')->default(3);
            $table->boolean('auto_close')->default(false);
            $table->unsignedSmallInteger('close_days')->default(14);
            $table->boolean('overdue_alerts')->default(true);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });
        DB::table('support_automation_settings')->insert(['id' => 1, 'created_at' => now(), 'updated_at' => now()]);

        Schema::table('support_tickets', function (Blueprint $table) {
            $table->timestamp('waiting_since')->nullable()->index();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('overdue_alerted_at')->nullable();
            $table->timestamp('auto_closed_at')->nullable();
        });
        // Existing waiting tickets have no reliable transition timestamp. Give them a full interval.
        DB::table('support_tickets')->where('status', 'waiting')->whereNotNull('verified_at')->update(['waiting_since' => now()]);
    }

    public function down(): void
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->dropIndex(['waiting_since']);
            $table->dropColumn(['waiting_since', 'reminded_at', 'overdue_alerted_at', 'auto_closed_at']);
        });
        Schema::dropIfExists('support_automation_settings');
    }
};

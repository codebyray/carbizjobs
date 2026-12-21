<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interviews', function (Blueprint $table) {
            $table->dateTime('day_reminded_at')->nullable();
            $table->dateTime('hour_reminded_at')->nullable();
            $table->dateTime('response_reminded_at')->nullable();
            $table->index(['status', 'response_reminded_at', 'updated_at'], 'interview_responses_due');
        });
        Schema::table('pipeline_entries', function (Blueprint $table) {
            $table->date('follow_up_on')->nullable();
            $table->dateTime('follow_up_reminded_at')->nullable();
            $table->dateTime('overdue_reminded_at')->nullable();
            $table->index(['overdue_reminded_at', 'follow_up_on'], 'pipeline_reminders_due');
        });
        Schema::table('pipeline_activities', function (Blueprint $table) {
            $table->string('follow_up_action', 16)->nullable();
            $table->date('follow_up_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pipeline_activities', function (Blueprint $table) {
            $table->dropColumn(['follow_up_action', 'follow_up_on']);
        });
        Schema::table('pipeline_entries', function (Blueprint $table) {
            $table->dropIndex('pipeline_reminders_due');
            $table->dropColumn(['follow_up_on', 'follow_up_reminded_at', 'overdue_reminded_at']);
        });
        Schema::table('interviews', function (Blueprint $table) {
            $table->dropIndex('interview_responses_due');
            $table->dropColumn(['day_reminded_at', 'hour_reminded_at', 'response_reminded_at']);
        });
    }
};

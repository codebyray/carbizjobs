<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interview_preparations', function (Blueprint $table) {
            $table->text('questions')->nullable();
            $table->mediumText('reflection')->nullable();
            $table->dateTime('follow_up_at')->nullable();
            $table->timestamp('follow_up_done_at')->nullable();
            $table->timestamp('follow_up_reminded_at')->nullable();
            $table->unsignedInteger('follow_up_version')->default(0);
            $table->index(['follow_up_reminded_at', 'follow_up_done_at', 'follow_up_at'], 'interview_follow_ups_due');
        });
    }

    public function down(): void
    {
        Schema::table('interview_preparations', function (Blueprint $table) {
            $table->dropIndex('interview_follow_ups_due');
            $table->dropColumn(['questions', 'reflection', 'follow_up_at', 'follow_up_done_at', 'follow_up_reminded_at', 'follow_up_version']);
        });
    }
};

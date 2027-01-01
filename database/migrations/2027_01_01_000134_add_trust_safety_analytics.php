<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DATES = [
        'profile_reports' => ['created_at', 'reviewed_at'],
        'message_reports' => ['created_at', 'reviewed_at'],
        'job_reports' => ['created_at'],
        'content_disputes' => ['created_at', 'resolved_at'],
    ];

    public function up(): void
    {
        // Historical holds and correction requests are not findings.
        Schema::table('profile_reports', fn (Blueprint $table) => $table->boolean('violation_confirmed')->default(false));
        foreach (self::DATES as $name => $dates) {
            Schema::table($name, function (Blueprint $table) use ($dates) {
                foreach ($dates as $date) {
                    $table->index($date);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::DATES as $name => $dates) {
            Schema::table($name, function (Blueprint $table) use ($dates) {
                foreach ($dates as $date) {
                    $table->dropIndex([$date]);
                }
            });
        }
        Schema::table('profile_reports', fn (Blueprint $table) => $table->dropColumn('violation_confirmed'));
    }
};

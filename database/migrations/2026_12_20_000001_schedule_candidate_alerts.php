<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_alerts', function (Blueprint $table) {
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('next_check_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('job_alerts', function (Blueprint $table) {
            $table->dropIndex(['next_check_at']);
            $table->dropColumn(['last_checked_at', 'next_check_at']);
        });
    }
};

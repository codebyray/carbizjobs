<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['job_listings', 'external_jobs'] as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index(['zip_code', 'expires_at']));
        }
    }

    public function down(): void
    {
        foreach (['job_listings', 'external_jobs'] as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex(['zip_code', 'expires_at']));
        }
    }
};

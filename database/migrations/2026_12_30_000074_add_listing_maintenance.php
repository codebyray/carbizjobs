<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->boolean('auto_renew')->default(false);
            $table->timestamp('confirmed_open_at')->nullable();
            $table->timestamp('stale_reminded_at')->nullable();
            $table->string('link_health', 16)->nullable();
            $table->unsignedSmallInteger('link_http_status')->nullable();
            $table->timestamp('link_checked_at')->nullable();
            $table->index(['auto_renew', 'expires_at']);
            $table->index(['status', 'link_checked_at']);
        });
    }

    public function down(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->dropIndex(['auto_renew', 'expires_at']);
            $table->dropIndex(['status', 'link_checked_at']);
            $table->dropColumn(['auto_renew', 'confirmed_open_at', 'stale_reminded_at', 'link_health', 'link_http_status', 'link_checked_at']);
        });
    }
};

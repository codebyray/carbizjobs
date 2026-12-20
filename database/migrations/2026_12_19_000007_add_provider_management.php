<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_sources', function (Blueprint $table) {
            $table->unsignedSmallInteger('priority')->default(50);
            $table->json('settings')->nullable();
            $table->json('sync_state')->nullable();
        });
        Schema::table('external_jobs', function (Blueprint $table) {
            $table->timestamp('hidden_at')->nullable();
        });
        Schema::create('provider_months', function (Blueprint $table) {
            $table->id();
            $table->string('slug');
            $table->date('month');
            $table->unique(['slug', 'month']);
            $table->unsignedInteger('requests')->default(0);
            $table->unsignedInteger('records')->default(0);
            $table->unsignedInteger('jobs_remaining')->nullable();
            $table->unsignedInteger('requests_remaining')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('revenue_cents')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_months');
        Schema::table('external_jobs', fn (Blueprint $table) => $table->dropColumn('hidden_at'));
        Schema::table('job_sources', fn (Blueprint $table) => $table->dropColumn(['priority', 'settings', 'sync_state']));
    }
};

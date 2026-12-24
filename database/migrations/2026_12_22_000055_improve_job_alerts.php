<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_alerts', function (Blueprint $table) {
            $table->string('delivery_time', 5)->nullable();
            $table->string('timezone', 64)->nullable();
        });
        Schema::table('external_jobs', fn (Blueprint $table) => $table->index('created_at'));

        Schema::create('job_alert_sends', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('channel', 8);
            $table->timestamp('created_at')->index();
        });

        Schema::table('job_alert_deliveries', function (Blueprint $table) {
            $table->foreignUuid('send_id')->nullable()->constrained('job_alert_sends')->nullOnDelete();
            $table->timestamp('clicked_at')->nullable()->index();
            $table->timestamp('applied_at')->nullable()->index();
        });

        Schema::create('external_job_alert_deliveries', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('external_job_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 8);
            $table->primary(['user_id', 'external_job_id', 'channel']);
            $table->foreignUuid('send_id')->nullable()->constrained('job_alert_sends')->nullOnDelete();
            $table->timestamp('clicked_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_job_alert_deliveries');
        Schema::table('job_alert_deliveries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('send_id');
            $table->dropIndex(['clicked_at']);
            $table->dropIndex(['applied_at']);
            $table->dropColumn(['clicked_at', 'applied_at']);
        });
        Schema::dropIfExists('job_alert_sends');
        Schema::table('external_jobs', fn (Blueprint $table) => $table->dropIndex(['created_at']));
        DB::table('job_alerts')->where('frequency', 'instant')->update(['frequency' => 'daily']);
        Schema::table('job_alerts', fn (Blueprint $table) => $table->dropColumn(['delivery_time', 'timezone']));
    }
};

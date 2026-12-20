<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_job_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('external_job_id')->constrained()->cascadeOnDelete();
            $table->string('event', 16);
            $table->string('source', 24);
            $table->uuid('visitor_id')->nullable();
            $table->timestamp('created_at')->index();
            $table->date('unique_day')->nullable();
            $table->unique(['external_job_id', 'event', 'visitor_id', 'unique_day'], 'external_event_daily');
        });

        // Only clicks and bookmarks that still exist have recoverable history.
        foreach (['job_clicks' => 'click', 'saved_jobs' => 'save'] as $table => $event) {
            $history = DB::table($table)->whereNotNull('external_job_id')
                ->where('created_at', '>=', now()->startOfDay()->subDays(179))
                ->select('external_job_id', 'created_at')->selectRaw("? as event, 'legacy' as source", [$event]);
            DB::table('external_job_events')->insertUsing(['external_job_id', 'created_at', 'event', 'source'], $history);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('external_job_events');
    }
};

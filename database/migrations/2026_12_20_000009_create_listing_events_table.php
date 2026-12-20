<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_listing_id')->constrained()->cascadeOnDelete();
            $table->string('event', 16);
            $table->string('source', 24);
            $table->uuid('visitor_id')->nullable();
            $table->timestamp('created_at');
            // Nullable for repeatable actions such as clicks or saving again after removal.
            $table->date('unique_day')->nullable();
            $table->unique(['job_listing_id', 'event', 'visitor_id', 'unique_day'], 'listing_event_daily');
            $table->index(['job_listing_id', 'created_at', 'event'], 'listing_event_period');
            $table->index('created_at');
        });

        // Only import what was actually recorded. Removed bookmarks and impressions have no history.
        foreach (['listing_views' => 'view', 'job_clicks' => 'click', 'saved_jobs' => 'save'] as $table => $event) {
            $history = DB::table($table)->whereNotNull('job_listing_id')
                ->where('created_at', '>=', now()->startOfDay()->subDays(179))
                ->select('job_listing_id', 'created_at')->selectRaw("? as event, 'legacy' as source", [$event])
                ->selectRaw($event === 'save' ? 'NULL as visitor_id' : 'visitor_id')
                ->selectRaw($event === 'view' ? 'date(created_at) as unique_day' : 'NULL as unique_day');
            DB::table('listing_events')->insertUsing(
                ['job_listing_id', 'created_at', 'event', 'source', 'visitor_id', 'unique_day'], $history
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_events');
    }
};

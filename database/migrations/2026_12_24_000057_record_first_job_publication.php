<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->timestamp('first_published_at')->nullable();
        });

        // Renewals and edits can replace or clear the current term. Prefer
        // the earliest surviving evidence, including for soft-deleted jobs.
        DB::table('job_listings')->whereIn('id', DB::table('moderation_reviews')
            ->where('status', 'published')->whereNotNull('job_listing_id')->select('job_listing_id'))
            ->update(['first_published_at' => DB::table('moderation_reviews')
                ->whereColumn('job_listing_id', 'job_listings.id')->where('status', 'published')
                ->selectRaw('min(created_at)')]);

        DB::table('job_listings')->whereNotNull('published_at')
            ->where(fn ($jobs) => $jobs->whereNull('first_published_at')->orWhereColumn('published_at', '<', 'first_published_at'))
            ->update(['first_published_at' => DB::raw('published_at')]);
    }

    public function down(): void
    {
        Schema::table('job_listings', fn (Blueprint $table) => $table->dropColumn('first_published_at'));
    }
};

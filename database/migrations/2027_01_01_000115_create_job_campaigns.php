<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_listing_id')->constrained()->cascadeOnDelete();
            $table->timestamp('published_at');
            $table->string('name', 80);
            $table->string('code', 16)->unique();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['owner_id', 'job_listing_id', 'created_at']);
        });

        Schema::table('listing_events', function (Blueprint $table) {
            $table->foreignId('job_campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->string('share_channel', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('listing_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('job_campaign_id');
            $table->dropColumn('share_channel');
        });
        Schema::dropIfExists('job_campaigns');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_listing_id')->constrained()->cascadeOnDelete();
            $table->uuid('visitor_id');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['job_listing_id', 'visitor_id']);
        });
        Schema::table('job_clicks', fn (Blueprint $table) => $table->index(['job_listing_id', 'visitor_id', 'created_at'], 'job_click_visitors'));
        Schema::create('job_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_listing_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('external_job_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 32);
            $table->text('details')->nullable();
            $table->char('report_key', 64)->unique();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('resolution', 20)->nullable();
            $table->timestamps();
            $table->index(['reviewed_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('job_clicks', fn (Blueprint $table) => $table->dropIndex('job_click_visitors'));
        Schema::dropIfExists('job_reports');
        Schema::dropIfExists('listing_views');
    }
};

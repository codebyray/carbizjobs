<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_offers', function (Blueprint $table) {
            $table->dateTime('hired_at')->nullable();
            $table->dateTime('hiring_started_at')->nullable();
            $table->foreignId('pipeline_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('closed_listing')->default(false);
            $table->unsignedInteger('other_decisions')->default(0);
            $table->index(['owner_id', 'hired_at']);
        });
        Schema::table('application_submissions', function (Blueprint $table) {
            $table->dateTime('hired_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('application_submissions', fn (Blueprint $table) => $table->dropColumn('hired_at'));
        Schema::table('job_offers', function (Blueprint $table) {
            $table->dropIndex(['owner_id', 'hired_at']);
            $table->dropConstrainedForeignId('pipeline_entry_id');
            $table->dropColumn(['hired_at', 'hiring_started_at', 'closed_listing', 'other_decisions']);
        });
    }
};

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
            $table->text('apply_url')->nullable()->change();
        });

        Schema::create('application_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_listing_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('job_title');
            $table->string('company_name');
            $table->text('applicant');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'job_listing_id']);
            $table->index(['job_listing_id', 'withdrawn_at', 'created_at'], 'submissions_inbox_index');
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        if (DB::table('job_listings')->whereNull('apply_url')->exists()) {
            throw new RuntimeException('Restore external destinations for on-site listings before rolling back.');
        }

        Schema::dropIfExists('application_submissions');
        Schema::table('job_listings', function (Blueprint $table) {
            $table->text('apply_url')->nullable(false)->change();
        });
    }
};

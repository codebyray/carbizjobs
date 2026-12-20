<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_listing_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('external_job_id')->nullable()->constrained()->nullOnDelete();
            // Only untouched bookmarks are removed when the candidate unsaves the job.
            $table->foreignId('saved_job_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('status', 24)->default('saved');
            $table->date('applied_on')->nullable();
            $table->text('label')->nullable();
            $table->text('notes')->nullable();
            $table->date('follow_up_on')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'job_listing_id']);
            $table->unique(['user_id', 'external_job_id']);
            $table->index(['user_id', 'status', 'updated_at']);
            $table->index(['reminded_at', 'follow_up_on']);
        });

        DB::table('job_applications')->insertUsing(
            ['user_id', 'job_listing_id', 'external_job_id', 'saved_job_id', 'created_at', 'updated_at'],
            DB::table('saved_jobs')->select('user_id', 'job_listing_id', 'external_job_id', 'id', 'created_at', 'created_at')
        );

        // Upgrade existing installations without replacing any customized role assignments.
        $candidate = Role::where(['name' => 'candidate', 'guard_name' => 'web'])->first();
        if ($candidate) {
            $candidate->givePermissionTo(Permission::findOrCreate('applications.own.update', 'web'));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('job_applications');
    }
};

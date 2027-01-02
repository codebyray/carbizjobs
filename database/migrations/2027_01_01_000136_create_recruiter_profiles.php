<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recruiter_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('hiring_member_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('title', 80);
            $table->string('intro', 300)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['employer_id', 'user_id']);
        });

        foreach (['contact_requests', 'job_invitations'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->foreignId('recruiter_profile_id')->nullable()->constrained()->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['contact_requests', 'job_invitations'] as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->dropConstrainedForeignId('recruiter_profile_id'));
        }
        Schema::dropIfExists('recruiter_profiles');
    }
};

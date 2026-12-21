<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hiring_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 16);
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
            $table->unique(['employer_id', 'owner_id', 'user_id']);
            $table->index(['user_id', 'accepted_at']);
        });
        Schema::table('pipeline_entries', function (Blueprint $table) {
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('pipeline_activities', function (Blueprint $table) {
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('team_note')->default(false);
            $table->boolean('assignment')->default(false);
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
        });
        // Existing notes and activity belong exclusively to the original owner.
        DB::table('pipeline_activities')->update(['actor_id' => DB::table('pipeline_entries')->select('user_id')
            ->whereColumn('pipeline_entries.id', 'pipeline_activities.pipeline_entry_id')]);
    }

    public function down(): void
    {
        Schema::table('pipeline_activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('actor_id');
            $table->dropConstrainedForeignId('assignee_id');
            $table->dropColumn(['team_note', 'assignment']);
        });
        Schema::table('pipeline_entries', fn (Blueprint $table) => $table->dropConstrainedForeignId('assigned_to'));
        Schema::dropIfExists('hiring_members');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recruiting_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pipeline_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('title');
            $table->date('due_on');
            $table->string('status', 16)->default('open');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['assignee_id', 'status', 'due_on']);
        });

        Schema::table('pipeline_activities', function (Blueprint $table) {
            $table->string('recommendation', 16)->nullable();
            $table->string('task_action', 16)->nullable();
            $table->foreignId('recruiting_task_id')->nullable()->constrained()->cascadeOnDelete();
        });

        Schema::create('pipeline_mentions', function (Blueprint $table) {
            $table->foreignId('pipeline_activity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['pipeline_activity_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pipeline_mentions');
        DB::table('pipeline_activities')->whereNotNull('task_action')->delete();
        Schema::table('pipeline_activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recruiting_task_id');
            $table->dropColumn(['recommendation', 'task_action']);
        });
        Schema::dropIfExists('recruiting_tasks');
    }
};

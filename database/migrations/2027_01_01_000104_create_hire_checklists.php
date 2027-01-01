<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hire_checklists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->text('items');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->unique(['owner_id', 'employer_id', 'name']);
        });

        Schema::create('hire_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_offer_id')->constrained('new_hires', 'job_offer_id')->cascadeOnDelete();
            $table->text('title');
            $table->string('assignee', 12);
            $table->smallInteger('day_offset');
            $table->date('completed_due_on')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['job_offer_id', 'completed_at', 'assignee']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hire_tasks');
        Schema::dropIfExists('hire_checklists');
    }
};

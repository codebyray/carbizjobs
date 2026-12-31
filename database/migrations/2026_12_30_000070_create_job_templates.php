<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('title', 150);
            $table->foreignId('job_category_id')->constrained();
            $table->foreignId('employment_type_id')->constrained();
            $table->string('summary', 500)->nullable();
            $table->text('description')->nullable();
            $table->text('benefits')->nullable();
            $table->boolean('is_confidential')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_templates');
    }
};

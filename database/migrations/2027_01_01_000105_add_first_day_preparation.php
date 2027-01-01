<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('new_hires', function (Blueprint $table) {
            $table->longText('first_day')->nullable();
            $table->unsignedInteger('first_day_revision')->default(0);
            $table->timestamp('first_day_shared_at')->nullable();
            $table->timestamp('first_day_acknowledged_at')->nullable();
        });

        Schema::create('hire_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_offer_id')->constrained('new_hires', 'job_offer_id')->cascadeOnDelete();
            $table->text('question');
            $table->text('answer')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
            $table->index(['job_offer_id', 'answered_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hire_questions');
        Schema::table('new_hires', fn (Blueprint $table) => $table->dropColumn([
            'first_day', 'first_day_revision', 'first_day_shared_at', 'first_day_acknowledged_at',
        ]));
    }
};

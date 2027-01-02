<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employer_reputations', function (Blueprint $table) {
            $table->json('previous_scores')->nullable();
        });

        Schema::create('reputation_improvements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_reputation_id')->constrained()->cascadeOnDelete();
            $table->string('category', 32);
            $table->text('plan');
            $table->decimal('baseline', 2, 1);
            $table->unsignedInteger('baseline_count');
            $table->decimal('target', 2, 1);
            $table->date('review_on');
            $table->string('status', 16)->default('active');
            $table->decimal('final_score', 2, 1)->nullable();
            $table->unsignedInteger('final_count')->nullable();
            $table->timestamp('finished_at')->nullable()->index();
            $table->timestamps();
            $table->index(['employer_reputation_id', 'status'], 'reputation_plans_status');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reputation_improvements');
        Schema::table('employer_reputations', fn (Blueprint $table) => $table->dropColumn('previous_scores'));
    }
};

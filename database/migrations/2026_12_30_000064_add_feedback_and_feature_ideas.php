<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feature_ideas', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->text('summary');
            $table->string('stage', 20)->default('review');
            $table->boolean('published')->default(false);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['published', 'stage']);
        });

        Schema::create('feature_votes', function (Blueprint $table) {
            $table->foreignId('feature_idea_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['feature_idea_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::table('support_tickets', function (Blueprint $table) {
            $table->string('feedback_type', 16)->nullable()->index();
            $table->foreignId('feature_idea_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('feature_idea_id');
            $table->dropIndex(['feedback_type']);
            $table->dropColumn('feedback_type');
        });
        Schema::dropIfExists('feature_votes');
        Schema::dropIfExists('feature_ideas');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_article_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('help_article_id')->constrained()->cascadeOnDelete();
            $table->char('voter', 64);
            $table->boolean('helpful');
            $table->timestamps();
            $table->unique(['help_article_id', 'voter']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_article_votes');
    }
};

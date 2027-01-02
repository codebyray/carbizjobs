<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employer_reputations', function (Blueprint $table) {
            $table->json('pending_themes')->nullable();
            $table->json('published_themes')->nullable();
            $table->text('response_draft')->nullable();
            $table->boolean('response_pending')->default(false)->index();
            $table->json('published_response')->nullable();
            $table->uuid('response_version')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employer_reputations', function (Blueprint $table) {
            $table->dropIndex(['response_pending']);
            $table->dropColumn(['pending_themes', 'published_themes', 'response_draft', 'response_pending', 'published_response', 'response_version']);
        });
    }
};

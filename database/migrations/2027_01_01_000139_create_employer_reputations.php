<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employer_reputations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('business_name');
            $table->json('totals');
            $table->json('pending')->nullable();
            $table->json('published')->nullable();
            $table->boolean('on_hold')->default(false);
            $table->uuid('version');
            $table->unique(['employer_id', 'owner_id', 'business_name'], 'reputation_identity');
        });

        // No link from this duplicate check to a particular rating, listing or time.
        Schema::create('reputation_participants', function (Blueprint $table) {
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->char('token', 64);
            $table->primary(['employer_id', 'token']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reputation_participants');
        Schema::dropIfExists('employer_reputations');
    }
};

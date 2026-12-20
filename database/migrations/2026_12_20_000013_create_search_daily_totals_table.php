<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_daily_totals', function (Blueprint $table) {
            $table->date('day');
            // Empty dimensions share a bucket. Nullable columns would defeat uniqueness.
            $table->string('department');
            $table->string('category');
            $table->string('state_code', 2);
            $table->string('city', 100);
            $table->unsignedBigInteger('searches');
            $table->unsignedBigInteger('no_results');
            $table->unsignedBigInteger('limited');
            $table->unsignedBigInteger('matches');
            $table->primary(['day', 'state_code', 'city', 'department', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_daily_totals');
    }
};

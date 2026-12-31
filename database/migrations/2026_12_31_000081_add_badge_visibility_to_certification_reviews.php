<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certification_reviews', function (Blueprint $table) {
            $table->boolean('badge_visible')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('certification_reviews', function (Blueprint $table) {
            $table->dropColumn('badge_visible');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pipeline_entries', function (Blueprint $table) {
            $table->boolean('auto_advance')->default(false);
        });
        Schema::table('pipeline_activities', function (Blueprint $table) {
            $table->boolean('automatic')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('pipeline_activities', function (Blueprint $table) {
            $table->dropColumn('automatic');
        });
        Schema::table('pipeline_entries', function (Blueprint $table) {
            $table->dropColumn('auto_advance');
        });
    }
};

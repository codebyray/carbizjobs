<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employers', fn (Blueprint $table) => $table->uuid('job_widget_id')->nullable()->unique());
    }

    public function down(): void
    {
        Schema::table('employers', function (Blueprint $table) {
            $table->dropUnique(['job_widget_id']);
            $table->dropColumn('job_widget_id');
        });
    }
};

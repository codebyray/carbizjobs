<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['job_listings', 'job_templates'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('program_type', 32)->nullable();
                $table->unsignedTinyInteger('program_months')->nullable();
                $table->string('advancement_path')->nullable();
                $table->boolean('mentorship')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['job_listings', 'job_templates'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn(['program_type', 'program_months', 'advancement_path', 'mentorship']);
            });
        }
    }
};

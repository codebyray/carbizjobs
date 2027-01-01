<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidate_profiles', function (Blueprint $table) {
            $table->string('career_stage', 24)->nullable();
            $table->text('school_name')->nullable();
            $table->boolean('show_school')->default(false);
            $table->string('training_program', 150)->nullable();
            $table->char('graduation_month', 7)->nullable();
            $table->text('practical_skills')->nullable();
            $table->text('certifications_in_progress')->nullable();
            $table->json('opportunity_types')->nullable();
            $table->json('schedule_preferences')->nullable();
            $table->char('available_from', 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('candidate_profiles', function (Blueprint $table) {
            $table->dropColumn([
                'career_stage', 'school_name', 'show_school', 'training_program', 'graduation_month',
                'practical_skills', 'certifications_in_progress', 'opportunity_types', 'schedule_preferences', 'available_from',
            ]);
        });
    }
};

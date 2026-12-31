<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['job_listings', 'job_templates'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                if ($name === 'job_templates') {
                    $table->string('pay_basis', 32)->nullable();
                }
                $table->json('ase_certifications')->nullable();
                $table->json('manufacturer_certifications')->nullable();
                $table->json('vehicle_brands')->nullable();
                $table->json('specialties')->nullable();
                $table->unsignedTinyInteger('experience_years')->nullable();
                $table->unsignedTinyInteger('guaranteed_hours')->nullable();
                $table->string('work_schedule', 32)->nullable();
                $table->string('weekends', 32)->nullable();
                $table->unsignedInteger('tool_allowance')->nullable();
                $table->unsignedInteger('uniform_allowance')->nullable();
                $table->unsignedInteger('sign_on_bonus')->nullable();
                $table->boolean('paid_training')->nullable();
                $table->boolean('certification_reimbursement')->nullable();
                $table->boolean('relocation_assistance')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['job_templates', 'job_listings'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropColumn([
                    'ase_certifications', 'manufacturer_certifications', 'vehicle_brands', 'specialties',
                    'experience_years', 'guaranteed_hours', 'work_schedule', 'weekends',
                    'tool_allowance', 'uniform_allowance', 'sign_on_bonus',
                    'paid_training', 'certification_reimbursement', 'relocation_assistance',
                    ...($name === 'job_templates' ? ['pay_basis'] : []),
                ]);
            });
        }
    }
};

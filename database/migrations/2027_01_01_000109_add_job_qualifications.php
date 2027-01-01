<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const FIELDS = [
        'required_skills', 'preferred_skills', 'required_specialties',
        'preferred_specialties', 'required_equipment', 'preferred_equipment',
    ];

    public function up(): void
    {
        foreach (['job_listings', 'job_templates'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                foreach (self::FIELDS as $field) {
                    $table->json($field)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['job_listings', 'job_templates'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(self::FIELDS));
        }
    }
};

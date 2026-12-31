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
                $table->json('preferred_ase_certifications')->nullable();
                $table->json('preferred_manufacturer_certifications')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['job_listings', 'job_templates'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn(['preferred_ase_certifications', 'preferred_manufacturer_certifications']);
            });
        }
    }
};

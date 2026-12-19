<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('states', function (Blueprint $table) {
            $table->char('code', 2)->primary();
            $table->string('name')->unique();
        });

        Schema::create('zip_codes', function (Blueprint $table) {
            $table->char('code', 5)->primary();
            $table->char('state_code', 2);
            $table->string('city', 100);
            $table->json('aliases');
            $table->decimal('latitude', 8, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->foreign('state_code')->references('code')->on('states');
            $table->unique(['code', 'state_code']);
            $table->index(['state_code', 'city']);
            $table->index(['latitude', 'longitude']);
        });

        foreach (['departments', 'job_categories', 'employment_types'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->id();
                if ($name === 'job_categories') {
                    $table->foreignId('department_id')->constrained();
                }
                $table->string('name');
                $table->string('slug')->unique();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employment_types');
        Schema::dropIfExists('job_categories');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('zip_codes');
        Schema::dropIfExists('states');
    }
};

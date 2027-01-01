<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Null means we don't know what was on the form at the time.
        foreach (['listing_events', 'application_submissions'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->boolean('has_screening')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['listing_events', 'application_submissions'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('has_screening'));
        }
    }
};

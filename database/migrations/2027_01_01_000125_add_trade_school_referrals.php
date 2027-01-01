<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['listing_events', 'application_origins'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('trade_school_id')->nullable()->constrained()->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['listing_events', 'application_origins'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('trade_school_id'));
        }
    }
};

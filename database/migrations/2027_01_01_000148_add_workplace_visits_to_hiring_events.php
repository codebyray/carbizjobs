<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hiring_events', function (Blueprint $table) {
            $table->string('visit_type', 24)->nullable();
            $table->text('visitor_requirements')->nullable();
            $table->index(['visit_type', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::table('hiring_events', function (Blueprint $table) {
            $table->dropIndex(['visit_type', 'starts_at']);
            $table->dropColumn(['visit_type', 'visitor_requirements']);
        });
    }
};

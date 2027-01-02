<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('application_submissions', function (Blueprint $table) {
            $table->mediumText('private_materials')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('application_submissions', fn (Blueprint $table) => $table->dropColumn('private_materials'));
    }
};

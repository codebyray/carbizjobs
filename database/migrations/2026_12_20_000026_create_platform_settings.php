<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('revision')->default(1);
            $table->json('options');
            $table->timestamps();
        });
        DB::table('platform_settings')->insert(['id' => 1, 'options' => '{}']);
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
    }
};

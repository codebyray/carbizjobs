<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interview_availabilities', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('enabled');
            $table->string('timezone', 64);
            $table->unsignedSmallInteger('buffer');
            $table->unsignedSmallInteger('notice');
            $table->json('hours');
            $table->json('exceptions');
            $table->unsignedInteger('revision');
            $table->timestamps();
        });

        Schema::table('interviews', function (Blueprint $table) {
            $table->dateTime('booking_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('interviews', function (Blueprint $table) {
            $table->dropColumn('booking_until');
        });
        Schema::dropIfExists('interview_availabilities');
    }
};

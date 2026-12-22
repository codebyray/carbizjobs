<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interviews', function (Blueprint $table) {
            $table->unsignedSmallInteger('round_number')->default(1);
            $table->string('round_type', 16)->default('general');
            $table->foreignId('interviewer_id')->nullable()->constrained('hiring_members')->nullOnDelete();
            $table->timestamp('interviewer_approved_at')->nullable();
            $table->text('preparation')->nullable();
            $table->string('attendance', 16)->nullable();
            $table->timestamp('recorded_at')->nullable();
            $table->unsignedInteger('management_revision')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('interviews', function (Blueprint $table) {
            $table->dropConstrainedForeignId('interviewer_id');
            $table->dropColumn(['round_number', 'round_type', 'interviewer_approved_at', 'preparation', 'attendance', 'recorded_at', 'management_revision']);
        });
    }
};

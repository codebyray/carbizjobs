<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('application_communications', function (Blueprint $table) {
            $table->text('next_steps')->nullable();
            $table->date('expected_response_on')->nullable();
        });

        Schema::create('application_interview_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('interview_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->string('action', 24);
            $table->dateTime('starts_at')->nullable();
            $table->timestamp('created_at');
            $table->unique(['interview_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_interview_events');
        Schema::table('application_communications', function (Blueprint $table) {
            $table->dropColumn(['next_steps', 'expected_response_on']);
        });
    }
};

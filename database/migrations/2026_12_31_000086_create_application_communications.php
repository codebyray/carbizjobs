<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('application_response_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('kind', 24);
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('application_communications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_submission_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 24);
            $table->text('body');
            $table->text('answer')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
            $table->index(['application_submission_id', 'id'], 'application_message_history');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_communications');
        Schema::dropIfExists('application_response_templates');
    }
};

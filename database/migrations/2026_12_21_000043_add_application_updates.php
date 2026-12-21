<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('application_submissions', function (Blueprint $table) {
            $table->string('invitation', 16)->nullable();
            $table->timestamp('invited_at')->nullable();
            $table->string('interview_reply', 16)->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('application_submissions', function (Blueprint $table) {
            $table->dropColumn(['invitation', 'invited_at', 'interview_reply', 'replied_at', 'rejected_at']);
        });
    }
};

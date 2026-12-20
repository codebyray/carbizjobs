<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_tickets', fn (Blueprint $table) => $table->foreignId('related_report_id')->nullable()->constrained('job_reports')->nullOnDelete());
        Schema::table('support_messages', fn (Blueprint $table) => $table->string('decision', 24)->nullable());
    }

    public function down(): void
    {
        Schema::table('support_messages', fn (Blueprint $table) => $table->dropColumn('decision'));
        Schema::table('support_tickets', fn (Blueprint $table) => $table->dropConstrainedForeignId('related_report_id'));
    }
};

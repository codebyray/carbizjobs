<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interviews', function (Blueprint $table) {
            $table->unsignedBigInteger('contact_request_id')->nullable()->change();
            $table->foreignId('application_submission_id')->nullable()->constrained()->cascadeOnDelete();
            $table->index(['application_submission_id', 'active_until'], 'interviews_application_active');
        });
    }

    public function down(): void
    {
        if (DB::table('interviews')->whereNotNull('application_submission_id')->exists()) {
            throw new RuntimeException('Archive and remove Quick Apply interviews before rolling back.');
        }

        Schema::table('interviews', function (Blueprint $table) {
            $table->dropIndex('interviews_application_active');
            $table->dropConstrainedForeignId('application_submission_id');
            $table->unsignedBigInteger('contact_request_id')->nullable(false)->change();
        });
    }
};

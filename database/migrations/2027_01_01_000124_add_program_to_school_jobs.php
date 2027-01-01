<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_job_listings', function (Blueprint $table) {
            $table->foreignId('school_program_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('featured_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('school_job_listings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('school_program_id');
            $table->dropIndex(['featured_at']);
            $table->dropColumn('featured_at');
        });
    }
};

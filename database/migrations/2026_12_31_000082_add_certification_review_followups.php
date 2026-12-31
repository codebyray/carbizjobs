<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certification_reviews', function (Blueprint $table) {
            $table->string('request_type', 20)->default('initial');
            $table->foreignId('previous_review_id')->nullable()->constrained('certification_reviews')->nullOnDelete();
            $table->text('appeal_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('certification_reviews', function (Blueprint $table) {
            $table->dropConstrainedForeignId('previous_review_id');
            $table->dropColumn(['request_type', 'appeal_reason']);
        });
    }
};

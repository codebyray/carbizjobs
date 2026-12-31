<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->uuid('token')->unique();
            $table->unsignedSmallInteger('created_count');
            $table->unsignedSmallInteger('duplicate_count');
            $table->unsignedSmallInteger('invalid_count');
            $table->timestamps();
        });

        Schema::table('job_listings', function (Blueprint $table) {
            $table->foreignId('listing_import_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('listing_import_id');
        });

        Schema::dropIfExists('listing_imports');
    }
};

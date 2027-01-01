<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('new_hires', function (Blueprint $table) {
            $table->foreignId('job_offer_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('stage', 16)->default('setup');
            $table->text('details')->nullable();
            $table->string('correction', 16)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });

        // Preserve the original confirmation date without opening letters or sending notices.
        DB::table('new_hires')->insertUsing(['job_offer_id', 'created_at', 'updated_at'],
            DB::table('job_offers')->where('status', 'accepted')->whereNotNull('hired_at')
                ->whereNull('superseded_at')->select('id', 'hired_at', 'hired_at'));
    }

    public function down(): void
    {
        Schema::dropIfExists('new_hires');
    }
};

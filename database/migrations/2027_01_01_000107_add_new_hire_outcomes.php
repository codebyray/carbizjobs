<?php

use App\Models\NewHire;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('new_hires', function (Blueprint $table) {
            $table->timestamp('candidate_withdrew_at')->nullable();
            $table->unsignedInteger('days_to_start')->nullable();
            $table->text('follow_ups')->nullable();
        });

        NewHire::whereNotNull('candidate_confirmed_at')->whereNotNull('employer_confirmed_at')
            ->with('offer:id,terms,resolved_at')->eachById(function (NewHire $hire) {
                DB::table('new_hires')->where('job_offer_id', $hire->getKey())
                    ->update(['days_to_start' => $hire->acceptanceDays()]);
            });
    }

    public function down(): void
    {
        Schema::table('new_hires', fn (Blueprint $table) => $table->dropColumn([
            'candidate_withdrew_at', 'days_to_start', 'follow_ups',
        ]));
    }
};

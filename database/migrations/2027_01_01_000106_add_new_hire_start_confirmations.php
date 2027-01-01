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
            $table->dateTime('check_in_opens_at')->nullable()->index();
            $table->timestamp('candidate_confirmed_at')->nullable();
            $table->timestamp('employer_confirmed_at')->nullable();
            $table->unsignedInteger('candidate_check_in_revision')->default(0);
            $table->unsignedInteger('employer_check_in_revision')->default(0);
        });

        // Backfill the UTC scheduling boundary without sending notices or modifying plan timestamps.
        NewHire::with('offer:id,terms')->eachById(function (NewHire $hire) {
            DB::table('new_hires')->where('job_offer_id', $hire->getKey())->whereNull('check_in_opens_at')
                ->update(['check_in_opens_at' => $hire->startDay()->utc()]);
        });
    }

    public function down(): void
    {
        Schema::table('new_hires', function (Blueprint $table) {
            $table->dropIndex(['check_in_opens_at']);
            $table->dropColumn(['check_in_opens_at', 'candidate_confirmed_at', 'employer_confirmed_at', 'candidate_check_in_revision', 'employer_check_in_revision']);
        });
    }
};

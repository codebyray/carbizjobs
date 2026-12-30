<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('launch_activity_days', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('active_on')->index();
            $table->primary(['user_id', 'active_on']);
        });

        Schema::table('conversion_visits', function (Blueprint $table) {
            $table->dateTime('signup_opened_at')->nullable();
            $table->dateTime('signup_completed_at')->nullable();
        });

        // An empty day after rollout is different from a day we never measured.
        $now = now('UTC');
        DB::table('platform_signals')->insert([
            'name' => 'launch:tracking', 'first_seen_at' => $now, 'seen_at' => $now, 'successful' => true,
        ]);
    }

    public function down(): void
    {
        DB::table('platform_signals')->where('name', 'launch:tracking')->delete();
        Schema::table('conversion_visits', function (Blueprint $table) {
            $table->dropColumn(['signup_opened_at', 'signup_completed_at']);
        });
        Schema::dropIfExists('launch_activity_days');
    }
};

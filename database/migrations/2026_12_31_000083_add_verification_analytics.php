<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verification_activity_days', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('active_on')->index();
            $table->string('action', 16);
            $table->primary(['user_id', 'active_on', 'action']);
        });

        Schema::table('certification_reviews', function (Blueprint $table) {
            $table->index('consented_at');
            $table->index('reviewed_at');
        });

        $now = now('UTC');
        DB::table('platform_signals')->insert([
            'name' => 'verification:tracking', 'first_seen_at' => $now, 'seen_at' => $now, 'successful' => true,
        ]);
    }

    public function down(): void
    {
        DB::table('platform_signals')->where('name', 'verification:tracking')->delete();
        Schema::table('certification_reviews', function (Blueprint $table) {
            $table->dropIndex(['consented_at']);
            $table->dropIndex(['reviewed_at']);
        });
        Schema::dropIfExists('verification_activity_days');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_provider_days', function (Blueprint $table) {
            $table->date('day');
            $table->string('provider', 20);
            $table->unsignedInteger('registrations')->default(0);
            $table->unsignedInteger('passwordless')->default(0);
            $table->unsignedInteger('links')->default(0);
            $table->unsignedInteger('sign_ins')->default(0);
            $table->primary(['day', 'provider']);
        });

        $now = now('UTC');
        DB::table('platform_signals')->insert([
            'name' => 'social:tracking', 'first_seen_at' => $now, 'seen_at' => $now, 'successful' => true,
        ]);
    }

    public function down(): void
    {
        DB::table('platform_signals')->where('name', 'social:tracking')->delete();
        Schema::dropIfExists('social_provider_days');
    }
};

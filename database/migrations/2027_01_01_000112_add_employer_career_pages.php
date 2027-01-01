<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employers', function (Blueprint $table) {
            $table->boolean('keep_careers_live')->default(false);
            $table->text('career_growth')->nullable();
            $table->json('career_locations')->nullable();
            $table->json('career_photos')->nullable();
            $table->string('career_video')->nullable();
        });
        Schema::table('subscription_plans', fn (Blueprint $table) => $table->boolean('career_media')->default(false));
        DB::table('subscription_plans')->whereIn('name', ['Pro', 'Premium'])->where('is_free', false)->update(['career_media' => true]);
    }

    public function down(): void
    {
        Schema::table('subscription_plans', fn (Blueprint $table) => $table->dropColumn('career_media'));
        Schema::table('employers', fn (Blueprint $table) => $table->dropColumn([
            'keep_careers_live', 'career_growth', 'career_locations', 'career_photos', 'career_video',
        ]));
    }
};

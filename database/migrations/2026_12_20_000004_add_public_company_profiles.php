<?php

use App\Support\CompanySlug;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employers', function (Blueprint $table) {
            $table->string('profile_slug', 180)->nullable()->unique();
            $table->string('cover_path')->nullable();
            $table->text('culture')->nullable();
            $table->text('benefits')->nullable();
        });

        DB::table('employers')->select('id', 'name')->chunkById(250, function ($companies) {
            foreach ($companies as $company) {
                DB::table('employers')->where('id', $company->id)->update([
                    'profile_slug' => CompanySlug::available($company->name),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('employers', function (Blueprint $table) {
            $table->dropUnique(['profile_slug']);
            $table->dropColumn(['profile_slug', 'cover_path', 'culture', 'benefits']);
        });
    }
};

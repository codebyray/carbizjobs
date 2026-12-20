<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('staff_two_factor_required')->default(false);
        });

        Schema::create('login_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('outcome', 24);
            $table->string('device', 80);
            $table->text('ip')->nullable();
            $table->unsignedBigInteger('version')->nullable();
            $table->timestamp('created_at')->index();
            $table->timestamp('last_active_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 40)->nullable();
            $table->boolean('alerted')->default(false);
            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'version', 'ended_at', 'last_active_at']);
        });

        $permission = Permission::findOrCreate('users.security', 'web');
        Role::where(['name' => 'admin', 'guard_name' => 'web'])->first()?->givePermissionTo($permission);
    }

    public function down(): void
    {
        Permission::where(['name' => 'users.security', 'guard_name' => 'web'])->first()?->delete();
        Schema::dropIfExists('login_activities');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('staff_two_factor_required'));
    }
};

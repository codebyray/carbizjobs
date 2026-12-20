<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('suspended_until')->nullable()->index();
            $table->unsignedInteger('moderation_version')->default(0);
        });
        Schema::table('admin_audit_events', function (Blueprint $table) {
            $table->unsignedBigInteger('actor_id')->nullable()->change();
            $table->string('previous_status', 24)->nullable();
            $table->string('new_status', 24)->nullable();
            $table->timestamp('suspended_until')->nullable();
            $table->text('comment')->nullable();
        });

        $permission = Permission::findOrCreate('users.moderate', 'web');
        Role::where(['name' => 'admin', 'guard_name' => 'web'])->first()?->givePermissionTo($permission);
    }

    public function down(): void
    {
        Permission::where(['name' => 'users.moderate', 'guard_name' => 'web'])->first()?->delete();
        DB::table('admin_audit_events')->whereNull('actor_id')->update(['actor_id' => 0]);
        Schema::table('admin_audit_events', function (Blueprint $table) {
            $table->unsignedBigInteger('actor_id')->nullable(false)->change();
            $table->dropColumn(['previous_status', 'new_status', 'suspended_until', 'comment']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['suspended_until']);
            $table->dropColumn(['suspended_until', 'moderation_version']);
        });
    }
};

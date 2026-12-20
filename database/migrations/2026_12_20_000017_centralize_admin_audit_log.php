<?php

use App\Models\AdminAuditEvent;
use App\Models\JobReport;
use App\Models\ModerationReview;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_audit_events', function (Blueprint $table) {
            $table->string('origin', 64)->nullable()->unique();
            $table->string('reference')->nullable();
            $table->longText('change_set')->nullable();
            $table->index(['created_at', 'id']);
            $table->index(['action', 'created_at']);
            $table->index(['outcome', 'created_at']);
        });

        $permission = Permission::findOrCreate('audit.view', 'web');
        Role::where(['name' => 'admin', 'guard_name' => 'web'])->first()?->givePermissionTo($permission);

        ModerationReview::eachById(fn ($review) => AdminAuditEvent::review($review));
        JobReport::whereNotNull('reviewed_at')->whereIn('resolution', ['resolved', 'dismissed'])
            ->eachById(fn ($report) => AdminAuditEvent::report($report));
    }

    public function down(): void
    {
        Permission::where(['name' => 'audit.view', 'guard_name' => 'web'])->first()?->delete();
        AdminAuditEvent::whereNotNull('origin')->delete();
        Schema::table('admin_audit_events', function (Blueprint $table) {
            $table->dropUnique(['origin']);
            $table->dropIndex(['created_at', 'id']);
            $table->dropIndex(['action', 'created_at']);
            $table->dropIndex(['outcome', 'created_at']);
            $table->dropColumn(['origin', 'reference', 'change_set']);
        });
    }
};

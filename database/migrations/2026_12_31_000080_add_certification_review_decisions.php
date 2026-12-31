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
        Schema::table('certification_reviews', function (Blueprint $table) {
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('superseded_at')->nullable();
            $table->text('feedback')->nullable();
            $table->text('internal_note')->nullable();
        });

        $permission = Permission::findOrCreate('certifications.review', 'web');
        Role::where(['name' => 'admin', 'guard_name' => 'web'])->first()?->givePermissionTo($permission);
    }

    public function down(): void
    {
        Permission::where(['name' => 'certifications.review', 'guard_name' => 'web'])->first()?->delete();
        Schema::table('certification_reviews', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewer_id');
            $table->dropColumn(['reviewed_at', 'superseded_at', 'feedback', 'internal_note']);
        });
    }
};

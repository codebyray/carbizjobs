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
        Schema::create('message_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('private_message_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at');
            $table->text('evidence');
            $table->string('reason', 24);
            $table->text('details')->nullable();
            $table->string('resolution', 24)->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('restricted_until')->nullable();
            $table->foreignId('lifted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('lifted_at')->nullable();
            $table->text('lift_note')->nullable();
            $table->timestamps();
            $table->index(['sender_id', 'restricted_until']);
            $table->index(['resolution', 'id']);
        });

        $permission = Permission::findOrCreate('messages.moderate', 'web');
        Role::where(['name' => 'admin', 'guard_name' => 'web'])->first()?->givePermissionTo($permission);
    }

    public function down(): void
    {
        Permission::where(['name' => 'messages.moderate', 'guard_name' => 'web'])->first()?->delete();
        Schema::dropIfExists('message_reports');
    }
};

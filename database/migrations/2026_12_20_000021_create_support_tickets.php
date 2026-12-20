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
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->uuid('reference')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->text('guest_name')->nullable();
            $table->text('guest_email')->nullable();
            $table->unsignedInteger('access_version')->default(1);
            $table->timestamp('verified_at')->nullable()->index();
            $table->string('subject', 150);
            $table->string('category', 32);
            $table->string('priority', 16)->default('normal');
            $table->string('status', 20)->default('open');
            $table->timestamp('last_activity_at')->index();
            $table->timestamp('first_response_at')->nullable();
            $table->timestamp('response_due_at')->nullable()->index();
            $table->timestamp('resolved_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['status', 'priority']);
        });

        Schema::create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('staff');
            $table->boolean('internal')->default(false);
            $table->text('body');
            $table->text('attachments')->nullable();
            $table->timestamps();
        });

        $permission = Permission::findOrCreate('support.manage', 'web');
        Role::where(['name' => 'admin', 'guard_name' => 'web'])->first()?->givePermissionTo($permission);
    }

    public function down(): void
    {
        Permission::where(['name' => 'support.manage', 'guard_name' => 'web'])->first()?->delete();
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_tickets');
    }
};

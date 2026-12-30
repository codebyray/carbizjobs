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
        Schema::create('employer_prospects', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->index();
            $table->string('email')->unique();
            $table->string('contact', 100)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 2)->nullable();
            $table->string('source', 80)->nullable();
            $table->string('stage', 20)->default('new')->index();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('follow_up_on')->nullable()->index();
            $table->unsignedInteger('reminder_version')->default(1);
            $table->timestamp('last_contact_at')->nullable();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamp('registered_at')->nullable();
            $table->timestamps();
        });

        Schema::create('prospect_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_prospect_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 30);
            $table->text('body')->nullable();
            $table->timestamps();
            $table->index(['employer_prospect_id', 'id']);
        });

        $permission = Permission::findOrCreate('prospects.manage', 'web');
        Role::where(['name' => 'admin', 'guard_name' => 'web'])->first()?->givePermissionTo($permission);
    }

    public function down(): void
    {
        Permission::where(['name' => 'prospects.manage', 'guard_name' => 'web'])->first()?->delete();
        Schema::dropIfExists('prospect_activities');
        Schema::dropIfExists('employer_prospects');
    }
};

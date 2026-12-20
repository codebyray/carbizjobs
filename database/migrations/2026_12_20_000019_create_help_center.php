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
        Schema::create('help_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 120)->unique();
            $table->string('description');
            $table->string('icon', 40)->default('book-open');
            $table->unsignedSmallInteger('position')->default(0);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });
        Schema::create('help_articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('help_category_id')->constrained()->restrictOnDelete();
            $table->string('title', 150);
            $table->string('slug', 180)->unique();
            $table->string('summary');
            $table->text('body');
            $table->string('audience', 20);
            $table->string('status', 20)->default('draft')->index();
            $table->boolean('is_faq')->default(false);
            $table->unsignedBigInteger('views')->default(0);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });

        $permission = Permission::findOrCreate('help.manage', 'web');
        Role::where(['name' => 'admin', 'guard_name' => 'web'])->first()?->givePermissionTo($permission);
    }

    public function down(): void
    {
        Permission::where(['name' => 'help.manage', 'guard_name' => 'web'])->first()?->delete();
        Schema::dropIfExists('help_articles');
        Schema::dropIfExists('help_categories');
    }
};

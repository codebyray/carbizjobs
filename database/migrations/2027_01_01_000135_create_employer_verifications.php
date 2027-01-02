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
        Schema::create('employer_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('business_name');
            $table->string('domain')->nullable();
            $table->string('method', 12);
            $table->string('status', 20);
            $table->boolean('renewal')->default(false);
            $table->text('email')->nullable();
            $table->string('code_hash')->nullable();
            $table->timestamp('code_expires_at')->nullable();
            $table->string('dns_token')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('domain_verified_at')->nullable();
            $table->text('statement')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->string('mime')->nullable();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('feedback')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->timestamps();
            $table->index(['employer_id', 'status']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('employer_verification_documents', function (Blueprint $table) {
            $table->foreignId('verification_id')->primary()->constrained('employer_verifications')->cascadeOnDelete();
            $table->longText('contents');
        });

        $permission = Permission::findOrCreate('employers.verify', 'web');
        Role::where(['name' => 'admin', 'guard_name' => 'web'])->first()?->givePermissionTo($permission);
    }

    public function down(): void
    {
        Permission::where(['name' => 'employers.verify', 'guard_name' => 'web'])->first()?->delete();
        Schema::dropIfExists('employer_verification_documents');
        Schema::dropIfExists('employer_verifications');
    }
};

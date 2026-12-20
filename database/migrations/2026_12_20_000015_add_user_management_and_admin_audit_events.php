<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('status', 24)->default('active')->index();
            $table->timestamp('last_login_at')->nullable()->index();
        });

        Schema::create('admin_audit_events', function (Blueprint $table) {
            $table->id();
            // Keep the original identifiers when either account is deleted.
            $table->unsignedBigInteger('actor_id')->index();
            $table->morphs('subject');
            $table->string('action', 64);
            $table->string('outcome', 24);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_audit_events');
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropIndex(['last_login_at']);
            $table->dropColumn(['status', 'last_login_at']);
        });
    }
};

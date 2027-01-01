<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('professional_references', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $table->text('requested_for')->nullable();
            $table->text('email')->nullable();
            $table->char('email_key', 64)->index();
            $table->char('token_hash', 64)->nullable()->unique();
            $table->string('status', 16)->default('pending');
            $table->unsignedTinyInteger('invitations')->default(0);
            $table->timestamp('invited_at');
            $table->timestamp('expires_at');
            $table->timestamp('consented_at')->nullable();
            $table->text('statement')->nullable();
            $table->timestamps();
        });

        Schema::create('professional_reference_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('professional_reference_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_request_id')->constrained()->cascadeOnDelete();
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->unique(['professional_reference_id', 'contact_request_id'], 'reference_contact_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('professional_reference_shares');
        Schema::dropIfExists('professional_references');
    }
};

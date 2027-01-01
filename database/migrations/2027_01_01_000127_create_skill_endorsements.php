<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skill_endorsements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_request_id')->constrained()->cascadeOnDelete();
            $table->char('skill_key', 64);
            $table->string('status', 16)->default('pending');
            $table->string('basis', 24)->nullable();
            $table->string('visibility', 16)->default('private');
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->index(['contact_request_id', 'status', 'skill_key'], 'endorsement_contact_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('skill_endorsements');
    }
};

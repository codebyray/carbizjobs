<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('founding_employers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('company_subscription_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('status', 16)->index();
            $table->timestamp('applied_at')->nullable();
            $table->timestamp('enrolled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('founding_employers');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employer_discovery_days', function (Blueprint $table) {
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->date('active_on')->index();
            $table->string('source', 24);
            $table->string('metric', 48);
            $table->unsignedBigInteger('total');
            $table->unique(['employer_id', 'owner_id', 'active_on', 'source', 'metric'], 'discovery_daily_metric');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employer_discovery_days');
    }
};

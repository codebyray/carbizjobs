<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portfolio_activity_days', function (Blueprint $table) {
            $table->foreignId('portfolio_project_id')->constrained()->cascadeOnDelete();
            $table->date('active_on')->index();
            $table->char('viewer_key', 64);
            $table->string('source', 16);
            $table->boolean('employer');
            $table->boolean('photo');
            $table->primary(['portfolio_project_id', 'active_on', 'viewer_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portfolio_activity_days');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('application_portfolio_projects', function (Blueprint $table) {
            $table->foreignId('application_submission_id')->constrained(indexName: 'portfolio_submission_fk')->cascadeOnDelete();
            $table->foreignId('portfolio_project_id')->constrained(indexName: 'portfolio_project_fk')->cascadeOnDelete();
            $table->primary(['application_submission_id', 'portfolio_project_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_portfolio_projects');
    }
};

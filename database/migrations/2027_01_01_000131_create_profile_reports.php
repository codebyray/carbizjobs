<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_reports', function (Blueprint $table) {
            $table->id();
            $table->char('report_key', 64)->unique();
            $table->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            // Keep the original target identifiable if a project is later removed.
            $table->unsignedBigInteger('portfolio_project_id')->nullable()->index();
            $table->unsignedInteger('revision');
            $table->string('part', 20);
            $table->text('label');
            $table->string('reason', 32);
            $table->text('details')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['reviewed_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_reports');
    }
};

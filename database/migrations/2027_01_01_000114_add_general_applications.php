<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employers', fn (Blueprint $table) => $table->boolean('accept_general_applications')->default(false));

        Schema::create('general_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('company_name');
            $table->string('department', 100);
            $table->text('applicant')->nullable();
            $table->timestamp('consented_at');
            $table->timestamp('community_at')->nullable();
            $table->timestamp('left_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->boolean('withdrawn')->default(false);
            $table->timestamps();
            $table->index(['owner_id', 'closed_at', 'created_at']);
            $table->index(['user_id', 'employer_id', 'closed_at']);
        });
        Schema::table('talent_pool_entries', fn (Blueprint $table) => $table->foreignId('general_application_id')->nullable()->constrained()->cascadeOnDelete());
    }

    public function down(): void
    {
        Schema::table('talent_pool_entries', fn (Blueprint $table) => $table->dropConstrainedForeignId('general_application_id'));
        Schema::dropIfExists('general_applications');
        Schema::table('employers', fn (Blueprint $table) => $table->dropColumn('accept_general_applications'));
    }
};

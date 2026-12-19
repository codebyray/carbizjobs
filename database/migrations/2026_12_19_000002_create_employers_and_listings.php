<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('status', 20)->default('pending')->index();
            $table->text('website')->nullable();
            $table->string('logo_path')->nullable();
            $table->text('description')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('address')->nullable();
            $this->location($table);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('job_listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->string('slug')->unique();
            $table->boolean('is_confidential')->default(false);
            $table->string('status', 24)->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $this->listing($table);
            $table->softDeletes();
            $table->index(['employer_id', 'status']);
            $table->index(['status', 'published_at', 'expires_at']);
        });

        Schema::create('job_sources', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('website')->nullable();
            $table->string('attribution')->nullable();
            $table->boolean('is_enabled')->default(false);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('job_import_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_source_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('running');
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('imported')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->unsignedInteger('removed')->default(0);
            $table->text('error')->nullable();
            $table->index(['job_source_id', 'started_at']);
        });

        Schema::create('external_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_source_id')->constrained()->cascadeOnDelete();
            $table->string('external_id');
            $table->string('company_name');
            $table->text('source_url');
            $table->timestamp('last_seen_at');
            $table->timestamp('withdrawn_at')->nullable();
            $this->listing($table);
            $table->unique(['job_source_id', 'external_id']);
            $table->index(['job_source_id', 'last_seen_at']);
            $table->index(['withdrawn_at', 'expires_at']);
        });
    }

    private function location(Blueprint $table): void
    {
        $table->string('city', 100)->nullable();
        $table->char('state_code', 2)->nullable();
        $table->char('zip_code', 5)->nullable();
        $table->foreign('state_code')->references('code')->on('states');
        $table->foreign(['zip_code', 'state_code'])->references(['code', 'state_code'])->on('zip_codes');
        $table->index(['state_code', 'city']);
    }

    private function listing(Blueprint $table): void
    {
        $table->foreignId('job_category_id')->constrained();
        $table->foreignId('employment_type_id')->constrained();
        $table->string('title');
        $table->text('summary')->nullable();
        $table->text('description')->nullable();
        $table->text('apply_url');
        $table->string('link_type', 20)->default('apply');
        $table->string('workplace', 20)->default('onsite');
        $this->location($table);
        $table->json('eligible_states')->nullable();
        $table->unsignedInteger('pay_min_cents')->nullable();
        $table->unsignedInteger('pay_max_cents')->nullable();
        $table->string('pay_basis', 30)->nullable();
        $table->string('pay_notes')->nullable();
        $table->string('deduplication_key', 128)->nullable()->index();
        $table->timestamp('published_at')->nullable()->index();
        $table->timestamp('expires_at')->nullable()->index();
        $table->timestamps();
    }

    public function down(): void
    {
        Schema::dropIfExists('external_jobs');
        Schema::dropIfExists('job_import_runs');
        Schema::dropIfExists('job_sources');
        Schema::dropIfExists('job_listings');
        Schema::dropIfExists('employers');
    }
};

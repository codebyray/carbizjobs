<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_schools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            $table->string('city');
            $table->string('state_code', 2)->index();
            $table->string('website', 500);
            $table->text('summary');
            $table->text('evidence');
            $table->string('status', 20)->index();
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('feedback')->nullable();
            $table->timestamps();
        });
        Schema::create('school_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trade_school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('credential', 80);
            $table->unsignedSmallInteger('months');
            $table->string('format', 32);
            $table->text('description');
            $table->string('url', 500)->nullable();
            $table->timestamps();
            $table->unique(['trade_school_id', 'name']);
        });
        Schema::create('school_partnerships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trade_school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->text('message');
            $table->string('status', 20)->index();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->unique(['trade_school_id', 'employer_id']);
        });
        foreach (['job_listings' => 'job_listing_id', 'hiring_events' => 'hiring_event_id'] as $tableName => $key) {
            Schema::create('school_'.$tableName, function (Blueprint $table) use ($key, $tableName) {
                $table->foreignId('trade_school_id')->constrained()->cascadeOnDelete();
                $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
                $table->foreignId($key)->constrained($tableName)->cascadeOnDelete();
                $table->primary(['trade_school_id', $key]);
            });
        }
    }

    public function down(): void
    {
        foreach (['school_hiring_events', 'school_job_listings', 'school_partnerships', 'school_programs', 'trade_schools'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->boolean('is_free')->default(false);
            $table->boolean('available')->default(true);
            $table->unsignedInteger('monthly_cents');
            $table->unsignedInteger('annual_cents');
            $table->unsignedInteger('monthly_contacts');
            $table->unsignedInteger('team_seats');
            $table->unsignedInteger('featured_credits');
            $table->unsignedInteger('highlighted_credits');
            $table->unsignedInteger('bump_credits');
            $table->boolean('advanced_search');
            $table->boolean('advanced_analytics');
            $table->boolean('bulk_actions');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });

        foreach ([
            ['Free', 0, 5, 1, 0, 0, 0],
            ['Pro', 2900, 30, 3, 1, 2, 3],
            ['Premium', 7900, 100, 10, 4, 6, 10],
        ] as [$name, $price, $contacts, $seats, $featured, $highlighted, $bumps]) {
            DB::table('subscription_plans')->insert([
                'name' => $name, 'is_free' => $price === 0,
                'monthly_cents' => $price, 'annual_cents' => $price * 10,
                'monthly_contacts' => $contacts, 'team_seats' => $seats,
                'featured_credits' => $featured, 'highlighted_credits' => $highlighted, 'bump_credits' => $bumps,
                'advanced_search' => $price > 0, 'advanced_analytics' => $price > 0, 'bulk_actions' => $name === 'Premium',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        Schema::create('company_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['employer_id', 'revoked_at', 'ends_at'], 'company_plan_access');
        });

        Schema::create('company_contact_usage', function (Blueprint $table) {
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->unsignedInteger('contacts');
            $table->primary(['employer_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_contact_usage');
        Schema::dropIfExists('company_subscriptions');
        Schema::dropIfExists('subscription_plans');
    }
};

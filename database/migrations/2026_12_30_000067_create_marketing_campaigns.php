<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 80)->unique();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('campaign_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketing_campaign_id')->constrained();
            $table->string('destination', 40);
            $table->string('source', 50);
            $table->string('medium', 50);
            $table->string('content', 80)->default('');
            $table->string('term', 80)->default('');
            $table->timestamps();
            $table->unique(['marketing_campaign_id', 'destination', 'source', 'medium', 'content', 'term'], 'campaign_variant');
        });

        Schema::create('marketing_visits', function (Blueprint $table) {
            $table->id();
            $table->char('visit_key', 64)->unique();
            $table->foreignId('campaign_link_id')->nullable()->constrained();
            $table->string('source', 50);
            $table->string('medium', 50);
            $table->timestamp('created_at')->index();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('role', 12)->nullable();
            $table->timestamp('registered_at')->nullable();
        });

        Schema::table('early_access_invitations', function (Blueprint $table) {
            $table->foreignId('marketing_visit_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('early_access_invitations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('marketing_visit_id');
        });
        Schema::dropIfExists('marketing_visits');
        Schema::dropIfExists('campaign_links');
        Schema::dropIfExists('marketing_campaigns');
    }
};

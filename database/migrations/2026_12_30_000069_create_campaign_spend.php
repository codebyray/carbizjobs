<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_spend', function (Blueprint $table) {
            $table->foreignId('marketing_campaign_id')->constrained();
            $table->date('day')->index();
            $table->unsignedBigInteger('amount_cents');
            $table->primary(['marketing_campaign_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_spend');
    }
};
